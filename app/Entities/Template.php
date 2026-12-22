<?php

namespace App\Entities;

class Template extends BaseEntity
{
    protected $casts = ['id' => '?integer'];

    /**
     * The PDF class for this template: 'template-001' -> App\Pdf\Template001.
     */
    public function getPdfClass(): string
    {
        return 'App\\Pdf\\' . str_replace('-', '', ucwords((string) $this->slug, '-'));
    }
}
