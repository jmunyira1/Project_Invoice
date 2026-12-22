<?php

namespace App\Controllers;

use App\Controllers\Concerns\ManagesAccount;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * One's own account: name, email, password, deletion.
 */
class Profile extends BaseController
{
    use ManagesAccount;

    public function edit(): string
    {
        return view('profile/edit', [
            'user'           => $this->user(),
            'askForPassword' => ! session()->getTempdata('magicLogin'),
        ]);
    }

    public function update(): ResponseInterface
    {
        return $this->saveAccount()
            ? redirect()->to(route('profile.edit'))->with('success', 'Profile updated.')
            : redirect()->to(route('profile.edit'))->withInput();
    }

    public function updatePassword(): ResponseInterface
    {
        // No withInput(): a password must not be kept in the session.
        return $this->savePassword()
            ? redirect()->to(route('profile.edit'))->with('success', 'Password changed.')
            : redirect()->to(route('profile.edit'))->with('_ci_validation_errors', $this->validator->getErrors());
    }

    public function destroy(): ResponseInterface
    {
        $user = $this->user();

        if (! service('passwords')->verify((string) (request_data()['delete_password'] ?? ''), (string) $user->password_hash)) {
            return redirect()->to(route('profile.edit'))
                ->with('_ci_validation_errors', ['delete_password' => 'The password is incorrect.']);
        }

        auth()->logout();
        model(UserModel::class)->delete($user->id, true);

        return redirect()->to(url_to('login'))->with('message', 'Your account has been deleted.');
    }
}
