<?php

declare(strict_types=1);

namespace Manuxi\SuluContentTransferBundle\Tests\Unit\Security;

use Manuxi\SuluContentTransferBundle\Exception\ImportDeniedException;
use Manuxi\SuluContentTransferBundle\Export\ArticleTemplates;
use Manuxi\SuluContentTransferBundle\Format\ManifestSource;
use Manuxi\SuluContentTransferBundle\Format\ReferenceLookup;
use Manuxi\SuluContentTransferBundle\Import\AnalysisContext;
use Manuxi\SuluContentTransferBundle\Import\ArticlePlanner;
use Manuxi\SuluContentTransferBundle\Import\Execute\ImportDecisions;
use Manuxi\SuluContentTransferBundle\Import\Plan\ArticleAction;
use Manuxi\SuluContentTransferBundle\Import\Plan\ImportPlan;
use Manuxi\SuluContentTransferBundle\Import\Plan\PlanArticle;
use Manuxi\SuluContentTransferBundle\Import\ReferenceResolver;
use Manuxi\SuluContentTransferBundle\Import\Target\TargetArticle;
use Manuxi\SuluContentTransferBundle\Import\Target\TargetDimension;
use Manuxi\SuluContentTransferBundle\Import\Target\TargetPage;
use Manuxi\SuluContentTransferBundle\Security\ArticleImportAccess;
use Manuxi\SuluContentTransferBundle\Security\ArticleSecurityContexts;
use Manuxi\SuluContentTransferBundle\Security\ImportAccess;
use Manuxi\SuluContentTransferBundle\Security\MediaCollectionLookup;
use Manuxi\SuluContentTransferBundle\Tests\Support\ImportFixtures;
use Manuxi\SuluContentTransferBundle\Tests\Unit\Import\Fake\FakeArticleTarget;
use Manuxi\SuluContentTransferBundle\Tests\Unit\Import\Fake\FakeMappings;
use Manuxi\SuluContentTransferBundle\Tests\Unit\Import\Fake\FakeReferenceTarget;
use Manuxi\SuluContentTransferBundle\Tests\Unit\Import\Fake\FakeSystemTarget;
use PHPUnit\Framework\TestCase;
use Sulu\Article\Infrastructure\Sulu\Admin\ArticleAdmin;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormGroup;
use Sulu\Bundle\AdminBundle\Metadata\GroupProviderInterface;
use Sulu\Component\Media\SystemCollections\SystemCollectionManagerInterface;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;

/**
 * Sulu keeps the template of an article per language, and the template decides the group whose permissions count.
 * The manifest names only the template of the first language. The permissions are checked in the group of the template
 * each language is actually written with: the real planner and the real access check, the user may do everything except
 * in the FAQ group, "same status as in the source" is on.
 */
class ImportAccessTemplatePerLanguageTest extends TestCase
{
    private const UUID = ImportFixtures::UUID;
    private const BLOG = 'blog-post';
    private const FAQ = 'faq-question';

    private FakeArticleTarget $articles;
    private FakeReferenceTarget $references;
    private FakeMappings $mappings;

    protected function setUp(): void
    {
        $this->articles = new FakeArticleTarget();
        $this->references = new FakeReferenceTarget();
        $this->mappings = new FakeMappings();
        $this->references->pages[ImportFixtures::PAGE] = new TargetPage(ImportFixtures::PAGE, 'your_webspace', ['de' => '/ziel', 'en' => '/target']);
    }

    public function testAnHonestPackageWithTheFaqTemplateIsRefused(): void
    {
        $plan = $this->plan(self::FAQ, ['de' => self::FAQ, 'en' => self::FAQ]);

        $this->assertRefused($plan, ArticleAction::CREATE, ArticleImportAccess::DENIED_ADD);
    }

    public function testABlogManifestWithFaqContentIsRefused(): void
    {
        $plan = $this->plan(self::BLOG, ['de' => self::FAQ, 'en' => self::FAQ]);

        $this->assertSame(self::FAQ, $plan->articles[0]->templateOf('de'));
        $this->assertRefused($plan, ArticleAction::CREATE, ArticleImportAccess::DENIED_ADD);
    }

    public function testAnArticleWithABlogAndAFaqLanguageIsRefusedForTheFaqLanguageOnly(): void
    {
        $plan = $this->plan(self::BLOG, ['de' => self::BLOG, 'en' => self::FAQ]);

        $access = $this->access()->describe($plan)[self::UUID];
        $this->assertSame(['de'], $access->add);
        $this->assertSame(['de'], $access->live);

        $this->assertRefused($plan, ArticleAction::CREATE, ArticleImportAccess::DENIED_ADD);
        // the German version alone lives in the blog group: that one may be imported and published
        $enforced = $this->access()->enforce($plan, new ImportDecisions([self::UUID => ArticleAction::CREATE], ['de'], true));
        $this->assertSame(ArticleAction::CREATE, $enforced->actions[self::UUID]);
    }

    public function testUpdatingABlogArticleWithFaqContentIsRefused(): void
    {
        // without the check per language the article would move from the blog group to the FAQ group
        $this->existing();
        $plan = $this->plan(self::BLOG, ['de' => self::FAQ, 'en' => self::FAQ]);

        $this->assertRefused($plan, ArticleAction::UPDATE, ArticleImportAccess::DENIED_EDIT, [self::UUID => ['de' => self::BLOG, 'en' => self::BLOG]]);
    }

    public function testUpdatingAnArticleThatIsInTheFaqGroupHereIsRefused(): void
    {
        $this->existing();
        $plan = $this->plan(self::BLOG, ['de' => self::BLOG, 'en' => self::BLOG]);

        $this->assertRefused($plan, ArticleAction::UPDATE, ArticleImportAccess::DENIED_EDIT, [self::UUID => ['de' => self::FAQ, 'en' => self::FAQ]]);
    }

    public function testAPackageWithDifferentTemplatesPerLanguageIsImportedByAUserWithBothGroups(): void
    {
        $plan = $this->plan(self::BLOG, ['de' => self::BLOG, 'en' => self::FAQ]);

        $enforced = $this->access(denyFaq: false)->enforce($plan, new ImportDecisions([self::UUID => ArticleAction::CREATE], null, true));

        $this->assertSame(ArticleAction::CREATE, $enforced->actions[self::UUID]);
        $this->assertSame(['de' => self::BLOG, 'en' => self::FAQ], array_map(static fn ($locale): ?string => $locale->template, $plan->articles[0]->locales));
    }

    public function testAPlanWithoutTheTemplatePerLanguageFallsBackToTheManifest(): void
    {
        // plans written before the template per language was kept (valid for a day after the update)
        $data = $this->plan(self::FAQ, ['de' => self::FAQ, 'en' => self::FAQ])->articles[0]->toArray();
        foreach ($data['locales'] as $i => $locale) {
            unset($data['locales'][$i]['template']);
        }
        $article = PlanArticle::fromArray($data);

        $this->assertSame(self::FAQ, $article->templateOf('de'));
        $this->assertRefused($this->planOf($article), ArticleAction::CREATE, ArticleImportAccess::DENIED_ADD);
    }

    private function existing(): void
    {
        $this->articles->articles[self::UUID] = new TargetArticle(self::UUID, [
            new TargetDimension('de', 'live', new \DateTimeImmutable('2026-10-17T09:00:00+00:00')),
            new TargetDimension('en', 'live', new \DateTimeImmutable('2026-10-17T09:00:00+00:00')),
        ]);
    }

    /**
     * @param array<string, array<string, string>> $present templates of the articles that exist here
     */
    private function assertRefused(ImportPlan $plan, string $action, string $reason, array $present = []): void
    {
        try {
            $this->access(true, $present)->enforce($plan, new ImportDecisions([self::UUID => $action], null, true));
            $this->fail('The import must be refused.');
        } catch (ImportDeniedException $exception) {
            $this->assertSame([self::UUID => $reason], $exception->reasons);
        }
    }

    /**
     * @param array<string, string> $templates template per language in the content of the article
     */
    private function plan(string $manifestTemplate, array $templates): ImportPlan
    {
        $data = [];
        foreach ($templates as $locale => $template) {
            $data[$locale] = ['template' => $template];
        }

        $planner = new ArticlePlanner($this->articles, new FakeSystemTarget(), $this->references, $this->mappings);
        $context = new AnalysisContext(
            '0123456789abcdef',
            false,
            [self::BLOG, self::FAQ],
            new ReferenceResolver($this->references, $this->mappings, '0123456789abcdef', new ReferenceLookup(), []),
        );

        return $this->planOf($planner->plan(ImportFixtures::entry(self::UUID, $data), ImportFixtures::item(self::UUID, $manifestTemplate), $context)->article);
    }

    private function planOf(PlanArticle $article): ImportPlan
    {
        return new ImportPlan(
            str_repeat('a', 32),
            new \DateTimeImmutable('2026-10-19 10:00'),
            new \DateTimeImmutable('2026-10-20 10:00'),
            new ManifestSource('0123456789abcdef', 'source.example', '3.0.9', '1.0.0'),
            new \DateTimeImmutable('2026-10-18 10:00'),
            [],
            false,
            'target',
            'target.example',
            [$article],
            [],
            [],
            [],
            [],
            [],
        );
    }

    /**
     * @param array<string, array<string, string>> $present
     */
    private function access(bool $denyFaq = true, array $present = []): ImportAccess
    {
        $faq = ArticleAdmin::getArticleSecurityContext('faq');
        $checker = $this->createMock(SecurityCheckerInterface::class);
        $checker->method('hasPermission')->willReturnCallback(
            static fn (SecurityCondition $condition): bool => !$denyFaq || $condition->getSecurityContext() !== $faq,
        );

        $provider = $this->createMock(GroupProviderInterface::class);
        $provider->method('getGroups')->willReturn([
            'blog' => new FormGroup('blog', 'Blog', [self::BLOG]),
            'faq' => new FormGroup('faq', 'FAQ', [self::FAQ]),
        ]);

        $templates = new class($present) implements ArticleTemplates {
            /** @param array<string, array<string, string>> $present */
            public function __construct(private readonly array $present)
            {
            }

            public function templateKeys(array $uuids): array
            {
                return array_intersect_key($this->present, array_flip($uuids));
            }
        };

        return new ImportAccess(
            $checker,
            new ArticleSecurityContexts($provider),
            $this->createMock(MediaCollectionLookup::class),
            $this->createMock(SystemCollectionManagerInterface::class),
            $templates,
        );
    }
}
