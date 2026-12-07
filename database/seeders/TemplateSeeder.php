<?php

namespace Database\Seeders;

use App\Models\Template;
use App\Services\TemplateBlueprintService;
use Illuminate\Database\Seeder;

class TemplateSeeder extends Seeder
{
    /**
     * Seed functional default website layout templates with safe view paths and section blueprints.
     */
    public function run(): void
    {
        $blueprintService = app(TemplateBlueprintService::class);
        $presets = $blueprintService->catalogPresets();

        foreach ($presets as $category => $preset) {
            Template::updateOrCreate(
                ['slug' => $category.'-blueprint'],
                [
                    'template_name' => $preset['label'],
                    'category' => $category,
                    'view_path' => $preset['view_path'],
                    'description' => $preset['description'],
                    'version' => '1.0.0',
                    'status' => 1,
                    'section_blueprint' => $blueprintService->defaultBlueprintForCategory($category),
                ]
            );
        }
    }
}
