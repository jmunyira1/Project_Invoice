<?php

namespace App\Entities;

class ProjectFile extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'project_id'      => 'integer',
        'uploaded_by'     => '?integer',
        'size'            => 'integer',
    ];

    public function getCategoryLabel(): string
    {
        return ucfirst((string) $this->category);
    }

    public function getHumanSize(): string
    {
        $bytes = (int) $this->size;

        if ($bytes < 1024) {
            return $bytes . ' B';
        }

        $units = ['KB', 'MB', 'GB', 'TB'];
        $i     = -1;

        do {
            $bytes /= 1024;
            $i++;
        } while ($bytes >= 1024 && $i < count($units) - 1);

        return round($bytes, 1) . ' ' . $units[$i];
    }

    public function getIcon(): string
    {
        $mime = (string) $this->mime;
        $ext  = strtolower(pathinfo((string) $this->original_name, PATHINFO_EXTENSION));

        return match (true) {
            str_contains($mime, 'pdf')                                             => 'bi-file-earmark-pdf',
            str_contains($mime, 'image')                                           => 'bi-file-earmark-image',
            str_contains($mime, 'word') || in_array($ext, ['doc', 'docx'], true)   => 'bi-file-earmark-word',
            str_contains($mime, 'sheet') || in_array($ext, ['xls', 'xlsx', 'csv'], true) => 'bi-file-earmark-spreadsheet',
            str_contains($mime, 'zip') || in_array($ext, ['zip', 'rar', '7z'], true) => 'bi-file-earmark-zip',
            default                                                                => 'bi-file-earmark',
        };
    }

    public function getCategoryBadge(): string
    {
        return match ($this->category) {
            'contract' => 'primary',
            'brief'    => 'info',
            'signed'   => 'success',
            default    => 'secondary',
        };
    }
}
