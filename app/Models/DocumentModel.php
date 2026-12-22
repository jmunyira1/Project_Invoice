<?php

namespace App\Models;

use App\Entities\Document;
use CodeIgniter\Model;

class DocumentModel extends Model
{
    protected $table         = 'documents';
    protected $returnType    = Document::class;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'organisation_id',
        'project_id',
        'payment_id',
        'template_id',
        'type',
        'number',
        'issue_date',
        'due_date',
        'notes',
        'file_path',
        'sent_at',
    ];
}
