<?php

namespace App\Controllers;

use App\Controllers\Concerns\ManagesAccount;
use App\Entities\User;
use App\Exceptions\ForbiddenException;
use App\Models\OrganisationModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The organisation's profile, logo and team (owners only, see the routes) and
 * one's own account (everyone).
 */
class Settings extends BaseController
{
    use ManagesAccount;

    public const CURRENCIES = ['KES', 'USD', 'GBP', 'EUR', 'ZAR', 'UGX', 'TZS'];
    private const ROLES     = 'owner,member';

    public function index(): string
    {
        $org   = $this->org();
        $users = model(UserModel::class);
        $tab   = (string) ($this->request->getGet('tab') ?? 'organisation');

        // Only owners may change the organisation.
        if ($tab === 'organisation' && ! $this->user()->isOwner()) {
            $tab = 'account';
        }

        return view('settings/index', [
            'org'     => $org,
            'members' => $users->withIdentities()->where('organisation_id', $org->id)->orderBy('name')->findAll(),
            'user'    => $this->user(),
            'tab'     => $tab,
            'askForPassword' => ! session()->getTempdata('magicLogin'),
        ]);
    }

    // ── Organisation ───────────────────────────────────────────────

    public function updateOrganisation(): ResponseInterface
    {
        $data = $this->validated([
            'name'             => 'required|max_length[255]',
            'email'            => 'required|valid_email|max_length[255]',
            'phone'            => 'permit_empty|max_length[50]',
            'address'          => 'permit_empty|max_length[1000]',
            'currency'         => 'required|in_list[' . implode(',', self::CURRENCIES) . ']',
            'kra_pin'          => ['label' => 'KRA PIN', 'rules' => 'permit_empty|max_length[20]'],
            'vat_registered'   => 'boolish',
            'default_tax_rate' => ['label' => 'Default tax rate', 'rules' => 'permit_empty|numeric|greater_than_equal_to[0]|less_than_equal_to[100]'],
            'etims_enabled'    => 'boolish',
            'invoice_due_days' => ['label' => 'Days to pay', 'rules' => 'required|is_natural|less_than_equal_to[365]'],
            'quote_valid_days' => ['label' => 'Days a quote is valid', 'rules' => 'required|is_natural|less_than_equal_to[365]'],
            'invoice_notes'    => ['label' => 'Text on every invoice', 'rules' => 'permit_empty|max_length[2000]'],
        ]);

        if ($data === null) {
            return $this->backTo('organisation');
        }

        // An unticked checkbox is not submitted at all.
        $data['vat_registered']   = filter_var($data['vat_registered'] ?? false, FILTER_VALIDATE_BOOL);
        $data['etims_enabled']    = filter_var($data['etims_enabled'] ?? false, FILTER_VALIDATE_BOOL);
        $data['default_tax_rate'] ??= 16;

        model(OrganisationModel::class)->update($this->org()->id, $data);

        return $this->backTo('organisation', 'Organisation profile updated.');
    }

    public function uploadLogo(): ResponseInterface
    {
        $valid = $this->validate([
            'logo' => [
                'label' => 'Logo',
                'rules' => 'uploaded[logo]|is_image[logo]|mime_in[logo,image/png,image/jpeg]|ext_in[logo,png,jpg,jpeg]|max_size[logo,2048]',
            ],
        ]);

        if (! $valid) {
            return $this->backTo('organisation');
        }

        $file = $this->request->getFile('logo');
        $name = $file->getRandomName();
        $file->move(upload_path('logos'), $name);

        $this->deleteLogoFile();
        model(OrganisationModel::class)->update($this->org()->id, ['logo_path' => 'logos/' . $name]);

        return $this->backTo('organisation', 'Logo updated.');
    }

    public function removeLogo(): ResponseInterface
    {
        $this->deleteLogoFile();
        model(OrganisationModel::class)->update($this->org()->id, ['logo_path' => null]);

        return $this->backTo('organisation', 'Logo removed.');
    }

    private function deleteLogoFile(): void
    {
        $path = $this->org()->logo_path;

        if ($path && is_file(upload_path($path))) {
            unlink(upload_path($path));
        }
    }

    // ── Team ───────────────────────────────────────────────────────

    public function inviteMember(): ResponseInterface
    {
        $data = $this->validated([
            'name'     => 'required|max_length[255]',
            'email'    => 'required|valid_email|max_length[254]',
            'role'     => 'required|in_list[' . self::ROLES . ']',
            'password' => 'required|min_length[8]|max_byte[72]',
        ]);
        $users = model(UserModel::class);

        if ($data !== null && $users->emailTaken(strtolower($data['email']))) {
            $this->validator->setError('email', 'This email address already has an account.');
            $data = null;
        }

        if ($data === null) {
            return $this->backTo('team');
        }

        $users->save(new User([
            'organisation_id' => $this->org()->id,
            'name'            => $data['name'],
            'role'            => $data['role'],
            'is_super_admin'  => false,
            'active'          => true,
            'email'           => strtolower($data['email']),
            'password'        => request_data()['password'], // as typed, not trimmed
        ]));

        return $this->backTo('team', "{$data['name']} has been added to the team.");
    }

    public function updateMemberRole(int $id): ResponseInterface
    {
        $member = $this->findMember($id);
        $data   = $this->validated(['role' => 'required|in_list[' . self::ROLES . ']']);

        if ($data === null) {
            return $this->backTo('team');
        }

        if ($data['role'] === 'member' && $this->isLastOwner($member)) {
            return $this->backTo('team', 'The organisation needs at least one owner.', 'error');
        }

        model(UserModel::class)->update($member->id, ['role' => $data['role']]);

        return $this->backTo('team', "{$member->name}'s role updated.");
    }

    public function removeMember(int $id): ResponseInterface
    {
        $member = $this->findMember($id);

        if ($member->id === $this->user()->id) {
            return $this->backTo('team', 'You cannot remove yourself.', 'error');
        }

        if ($this->isLastOwner($member)) {
            return $this->backTo('team', 'Cannot remove the last owner.', 'error');
        }

        model(UserModel::class)->delete($member->id, true);

        return $this->backTo('team', "{$member->name} removed from the team.");
    }

    private function findMember(int $id): User
    {
        $member = model(UserModel::class)->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if ($member->organisation_id !== $this->org()->id) {
            throw new ForbiddenException();
        }

        return $member;
    }

    private function isLastOwner(User $member): bool
    {
        return $member->isOwner() && model(UserModel::class)->ownerCount($this->org()->id) <= 1;
    }

    // ── One's own account ──────────────────────────────────────────

    public function updateProfile(): ResponseInterface
    {
        return $this->saveAccount()
            ? $this->backTo('account', 'Profile updated.')
            : $this->backTo('account');
    }

    public function updatePassword(): ResponseInterface
    {
        return $this->savePassword()
            ? $this->backTo('password', 'Password changed successfully.')
            : $this->backTo('password');
    }

    /**
     * Back to a tab of the settings page: with a message, or with the form's
     * mistakes when there is none.
     */
    private function backTo(string $tab, ?string $message = null, string $level = 'success'): ResponseInterface
    {
        $redirect = redirect()->to(route('settings.index', ['tab' => $tab]));

        if ($message !== null) {
            return $redirect->with($level, $message);
        }

        // What withInput() does, but passwords are never kept in the session.
        $input = array_diff_key(request_data(), array_flip(['password', 'password_confirmation', 'current_password']));

        return $redirect
            ->with('_ci_old_input', ['get' => [], 'post' => $input])
            ->with('_ci_validation_errors', $this->validator->getErrors());
    }
}
