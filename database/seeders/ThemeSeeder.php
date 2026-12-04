<?php

namespace Database\Seeders;

use App\Models\Theme;
use App\Services\StyleResolverService;
use Illuminate\Database\Seeder;

class ThemeSeeder extends Seeder
{
    /**
     * Seed the four foundational CodeBaseHub visual themes (Gothic, Modern, Elegant, Minimal).
     */
    public function run(): void
    {
        $resolver = app(StyleResolverService::class);
        $presets = $resolver->presets();

        foreach (StyleResolverService::THEME_TYPES as $type) {
            $preset = $presets[$type];
            $structuredAppearance = $resolver->defaultStructuredAppearance($type);

            Theme::updateOrCreate(
                ['slug' => $preset['slug']],
                [
                    'theme_name' => $preset['theme_name'],
                    'description' => $preset['description'],
                    'version' => $preset['version'],
                    'status' => 1,
                    'appearance' => $structuredAppearance,
                ]
            );
        }
    }
}
