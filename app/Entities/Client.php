<?php

namespace App\Entities;

use App\Models\ProjectModel;

class Client extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'projects_count'  => '?integer',
    ];

    /**
     * The client's projects, newest first, each with its deliverables_count.
     *
     * @return list<Project>
     */
    public function getProjects(): array
    {
        return $this->relation('projects', fn () => model(ProjectModel::class)
            ->withDeliverablesCount()
            ->where('projects.client_id', $this->id)
            ->orderBy('projects.created_at', 'DESC')
            ->orderBy('projects.id', 'DESC')
            ->findAll());
    }

    public function getInitials(): string
    {
        return self::initialsOf($this->name);
    }

    /**
     * Total value of this client's projects (before VAT), as each project's
     * own page shows it: the agreed value, or else its deliverables.
     */
    public function getTotalProjectValue(): float
    {
        return self::sum($this->getProjects(), 'total_value');
    }
}
