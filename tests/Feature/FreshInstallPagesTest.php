<?php

namespace Tests\Feature;

/**
 * The same checks as EveryPageTest, on a brand-new site: /install plus
 * migrations only, without any of the old /updates/vX-Y-Z pages.
 */
class FreshInstallPagesTest extends EveryPageTest
{
    protected function runLegacyUpdatePages(): void
    {
        // A fresh install never runs the old update pages.
    }
}
