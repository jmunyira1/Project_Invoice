<?php

namespace App\Entities;

/**
 * What money is spent on. A direct category is a cost of the work sold (goods,
 * freelancers), the others are the costs of running the business.
 */
class ExpenseCategory extends BaseEntity
{
    protected $casts = [
        'id'              => '?integer',
        'organisation_id' => 'integer',
        'is_direct'       => 'boolean',
    ];
}
