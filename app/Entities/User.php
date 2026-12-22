<?php

namespace App\Entities;

use App\Models\OrganisationModel;
use CodeIgniter\Shield\Entities\User as ShieldUser;

/**
 * Shield's user plus the app's columns: organisation_id, name, role
 * (owner | member) and is_super_admin.
 */
class User extends ShieldUser
{
    protected $casts = [
        'id'              => '?integer',
        'active'          => 'int-bool',
        'permissions'     => 'array',
        'groups'          => 'array',
        'organisation_id' => '?integer',
        'is_super_admin'  => 'boolean',
    ];

    private ?Organisation $organisationCache = null;

    public function getOrganisation(): ?Organisation
    {
        if ($this->organisationCache === null && $this->organisation_id) {
            $this->organisationCache = model(OrganisationModel::class)->find($this->organisation_id);
        }

        return $this->organisationCache;
    }

    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * Initials for the avatar circle in the navbar.
     */
    public function getInitials(): string
    {
        $words    = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $initials = '';

        foreach (array_slice(array_filter($words), 0, 2) as $word) {
            $initials .= strtoupper(substr($word, 0, 1));
        }

        return $initials;
    }
}
