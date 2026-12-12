<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use App\Services\CategoryHierarchy;
use Illuminate\Console\Command;

/**
 * Explicit, idempotent organization of the category tree (ADR-019):
 * creates the three main categories (البلاستيك، الورقيات، المنظفات)
 * if missing and nests the existing categories under the fitting main.
 *
 * Safety contract:
 * - Never runs automatically: not part of DatabaseSeeder and no
 *   migration calls it, so a live catalog is reorganized only when the
 *   owner/coordinator runs this command deliberately.
 * - Create-only for existing rows: name, description, sort order and
 *   active flag are never overwritten, and a parent already set in
 *   Filament is never changed. The only fill is an empty parent_id on
 *   a known subcategory. Re-running changes nothing.
 * - Slugs, products, images and prices are untouched; existing
 *   /categories/{slug} links keep working. المنظفات starts empty and
 *   hidden from storefront listings until it has visible products.
 */
class OrganizeCategories extends Command
{
    protected $signature = 'shmri:organize-categories';

    protected $description = 'Create the main categories (البلاستيك، الورقيات، المنظفات) and nest existing categories under them (idempotent, create-only)';

    public function handle(CategoryHierarchy $hierarchy): int
    {
        $result = $hierarchy->organize();

        foreach (CategoryHierarchy::ROOTS as $slug => $data) {
            $this->info(in_array($slug, $result['created'], true)
                ? "created main category: {$data['name']} ({$slug})"
                : "exists, untouched: {$data['name']} ({$slug})");
        }

        foreach ($result['attached'] as $childSlug => $parentSlug) {
            $this->info("nested: {$childSlug} under {$parentSlug}");
        }

        foreach ($result['conflicts'] as $slug) {
            $this->warn("skipped: slug {$slug} is taken by a presentation category");
        }

        if ($result['attached'] === []) {
            $this->info('no parentless known subcategories to nest');
        }

        app(AuditLogger::class)->log('catalog.categories_organized', null, null, [
            'created_roots' => $result['created'],
            'attached' => $result['attached'],
            'conflicts' => $result['conflicts'],
        ]);

        return $result['conflicts'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
