<?php

declare(strict_types=1);

namespace Manuxi\SuluContentTransferBundle\Export;

/**
 * What the user who exports may see besides the selected articles. The package describes linked contacts and articles
 * so another system can find them; it does not describe more than the user could see here.
 *
 * Without it (the console), the package describes everything the articles refer to.
 */
interface ExportVisibility
{
    /**
     * Whether the e-mail addresses of linked contacts go into the package (they need the permission to view contacts).
     */
    public function mayViewContactDetails(): bool;

    /**
     * The linked articles the user may view in at least one language; the others are left out of the description.
     *
     * @param list<string> $uuids
     *
     * @return list<string>
     */
    public function viewableArticles(array $uuids): array;
}
