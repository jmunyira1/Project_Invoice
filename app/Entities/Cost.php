<?php

namespace App\Entities;

class Cost extends BaseEntity
{
    protected $casts = [
        'id'          => '?integer',
        'project_id'  => 'integer',
        'amount'      => 'float',
        'incurred_on' => '?datetime',
    ];
}
