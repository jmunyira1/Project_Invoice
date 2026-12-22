<?php

namespace App\Models;

use App\Entities\ProjectFile;
use CodeIgniter\Model;

class ProjectFileModel extends Model
{
    protected $table         = 'project_files';
    protected $returnType    = ProjectFile::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'project_id',
        'uploaded_by',
        'category',
        'original_name',
        'path',
        'mime',
        'size',
    ];
}
