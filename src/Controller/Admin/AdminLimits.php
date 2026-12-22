<?php

declare(strict_types=1);

namespace Manuxi\SuluContentTransferBundle\Controller\Admin;

/**
 * Limits of the admin endpoints. The console commands do not have them: larger packages are exported and imported there.
 */
final class AdminLimits
{
    /**
     * Articles the admin exports at once, and articles a package may hold to be imported in the admin.
     */
    public const MAX_ARTICLES = 500;

    private function __construct()
    {
    }
}
