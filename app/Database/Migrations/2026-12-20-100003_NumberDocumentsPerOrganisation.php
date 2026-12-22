<?php

namespace App\Database\Migrations;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Migration;

/**
 * Document numbers (INV-2612-001) are counted per organisation, but the
 * original schema made them unique across all organisations, so the second
 * organisation to issue its first invoice of a month got a database error.
 * Make them unique within each organisation instead.
 */
class NumberDocumentsPerOrganisation extends Migration
{
    public function up(): void
    {
        $this->db->query('ALTER TABLE documents ADD UNIQUE KEY documents_organisation_number_unique (organisation_id, number)');
        $this->dropUniqueNumberIndex();
    }

    public function down(): void
    {
        $duplicates = $this->db->query('SELECT number FROM documents GROUP BY number HAVING COUNT(*) > 1 LIMIT 1')->getNumRows();

        if ($duplicates > 0) {
            CLI::write('Kept document numbers unique per organisation: some organisations now share a number.', 'yellow');

            return;
        }

        $this->db->query('ALTER TABLE documents ADD UNIQUE KEY documents_number_unique (number)');
        $this->db->query('ALTER TABLE documents DROP INDEX documents_organisation_number_unique');
    }

    /**
     * Drop the unique index on `number` alone, whatever it is called (Laravel
     * and CodeIgniter name indexes differently).
     */
    private function dropUniqueNumberIndex(): void
    {
        foreach ($this->db->getIndexData('documents') as $index) {
            if ($index->type === 'UNIQUE' && $index->fields === ['number']) {
                $this->db->query('ALTER TABLE documents DROP INDEX ' . $this->db->escapeIdentifiers($index->name));
            }
        }
    }
}
