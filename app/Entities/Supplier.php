<?php

namespace App\Entities;

/**
 * Someone the business pays: a shop or company, or a freelancer.
 */
class Supplier extends BaseEntity
{
    public const TYPES = [
        'supplier'   => 'Supplier',
        'freelancer' => 'Freelancer or casual',
    ];

    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
    ];

    public function isFreelancer(): bool
    {
        return $this->type === 'freelancer';
    }

    public function getTypeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function getInitials(): string
    {
        return self::initialsOf($this->name);
    }
}
