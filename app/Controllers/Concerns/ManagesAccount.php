<?php

namespace App\Controllers\Concerns;

use App\Models\UserModel;

/**
 * Changing one's own name, email and password: on the profile page and on the
 * settings page.
 */
trait ManagesAccount
{
    /**
     * Save the user's name and email. False when the form has mistakes.
     */
    protected function saveAccount(): bool
    {
        $data = $this->validated([
            'name'  => 'required|max_length[255]',
            'email' => 'required|valid_email|max_length[254]',
        ]);

        if ($data === null) {
            return false;
        }

        $users = model(UserModel::class);
        $user  = $this->user();
        $email = strtolower($data['email']);

        if ($users->emailTaken($email, $user->id)) {
            $this->validator->setError('email', 'This email address is already in use.');

            return false;
        }

        $user->fill(['name' => $data['name'], 'email' => $email]);
        $users->save($user);

        return true;
    }

    /**
     * Save a new password. False when the form has mistakes.
     *
     * The current password is needed, except just after logging in with a link
     * sent by email: that is how someone who forgot their password sets a new
     * one.
     */
    protected function savePassword(): bool
    {
        $user     = $this->user();
        $viaLink  = (bool) session()->getTempdata('magicLogin');
        $input    = request_data();
        $rules    = [
            'password'              => ['label' => 'New password', 'rules' => 'required|max_byte[72]|strong_password[]'],
            'password_confirmation' => ['label' => 'Password confirmation', 'rules' => 'required|matches[password]'],
        ];

        if (! $viaLink) {
            $rules['current_password'] = ['label' => 'Current password', 'rules' => 'required'];
        }

        // Not through validated(): passwords are not trimmed.
        if (! $this->validateData($input, $rules)) {
            return false;
        }

        if (! $viaLink && ! service('passwords')->verify((string) $input['current_password'], (string) $user->password_hash)) {
            $this->validator->setError('current_password', 'Current password is incorrect.');

            return false;
        }

        $user->fill(['password' => $input['password']]);
        model(UserModel::class)->save($user);

        session()->removeTempdata('magicLogin');
        // Log out other devices that were remembered.
        auth('session')->forget($user);

        return true;
    }
}
