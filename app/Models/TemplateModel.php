<?php

namespace App\Models;

use App\Entities\Template;
use CodeIgniter\Model;

class TemplateModel extends Model
{
    protected $table         = 'templates';
    protected $returnType    = Template::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'name',
        'slug',
        'description',
        'preview_path',
    ];
}
