<?php

namespace App\Database\Seeds;

use App\Models\DocumentModel;
use App\Models\OrganisationModel;
use App\Models\TemplateModel;
use CodeIgniter\Database\Seeder;

/**
 * The PDF templates. The class that draws a template is found by its slug:
 * 'template-001' is App\Pdf\Template001.
 */
class TemplateSeeder extends Seeder
{
    private const TEMPLATES = [
        [
            'name'        => 'Classic',
            'slug'        => 'template-001',
            'description' => 'Left-aligned masthead — brand on the left, title on the right, with a Bill-To column beside the invoice details. Clean and monochrome.',
        ],
        [
            'name'        => 'Centered',
            'slug'        => 'template-002',
            'description' => 'Centered title with side-by-side From / Bill-To blocks. Minimal, understated and monochrome.',
        ],
        [
            'name'        => 'Accent',
            'slug'        => 'template-003',
            'description' => 'A coloured header band with a reversed white title and an accent-coloured total. A bolder, more branded look.',
        ],
    ];

    public function run(): void
    {
        $templates = model(TemplateModel::class);

        foreach (self::TEMPLATES as $data) {
            $existing = $templates->where('slug', $data['slug'])->first();

            $existing === null
                ? $templates->insert($data)
                : $templates->update($existing->id, $data);
        }

        $this->retireTemplate004();
    }

    /**
     * An early version had a fourth template. Move organisations off it, and
     * delete it unless documents still use it.
     */
    private function retireTemplate004(): void
    {
        $templates = model(TemplateModel::class);
        $legacy    = $templates->where('slug', 'template-004')->first();

        if ($legacy === null) {
            return;
        }

        model(OrganisationModel::class)
            ->where('default_template_id', $legacy->id)
            ->set('default_template_id', $templates->where('slug', 'template-001')->first()->id)
            ->update();

        if (model(DocumentModel::class)->where('template_id', $legacy->id)->countAllResults() === 0) {
            $templates->delete($legacy->id);
        }
    }
}
