<?php

namespace App\Models;

use App\Entities\User;
use CodeIgniter\Shield\Models\UserModel as ShieldUserModel;

/**
 * Shield's user provider with the app's own columns. Emails and password
 * hashes are not in `users`: Shield keeps them in `auth_identities`.
 */
class UserModel extends ShieldUserModel
{
    protected $returnType = User::class;

    protected function initialize(): void
    {
        parent::initialize();

        $this->allowedFields = [
            ...$this->allowedFields,
            'organisation_id',
            'name',
            'role',
            'is_super_admin',
        ];
    }

    /**
     * How many owners an organisation has.
     */
    public function ownerCount(int $organisationId): int
    {
        return $this->where('organisation_id', $organisationId)->where('role', 'owner')->countAllResults();
    }

    /**
     * Is this email already used to log in (by someone else)?
     */
    public function emailTaken(string $email, ?int $exceptUserId = null): bool
    {
        $builder = $this->db->table('auth_identities')
            ->where('type', 'email_password')
            ->where('secret', $email);

        if ($exceptUserId !== null) {
            $builder->where('user_id !=', $exceptUserId);
        }

        return $builder->countAllResults() > 0;
    }
}
