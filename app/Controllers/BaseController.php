<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Organisation;
use App\Entities\Project;
use App\Entities\User;
use App\Exceptions\ForbiddenException;
use App\Models\AccountModel;
use App\Models\ExpenseCategoryModel;
use App\Models\ProjectModel;
use Closure;
use CodeIgniter\Controller;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * What the app's controllers share.
 *
 * @property IncomingRequest $request
 */
abstract class BaseController extends Controller
{
    // ── Who is asking, and may they? ───────────────────────────────

    protected function user(): User
    {
        return auth()->user() ?? throw new ForbiddenException();
    }

    protected function org(): Organisation
    {
        return current_org() ?? throw new ForbiddenException();
    }

    /**
     * A record of the user's own organisation: 404 if it does not exist, 403
     * if it is another organisation's.
     *
     * @template T of BaseEntity
     *
     * @param class-string $modelClass
     *
     * @return T
     */
    protected function findOwned(string $modelClass, int $id): BaseEntity
    {
        $record = model($modelClass)->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if ($record->organisation_id !== $this->org()->id) {
            throw new ForbiddenException();
        }

        return $record;
    }

    protected function findProject(int $id): Project
    {
        return $this->findOwned(ProjectModel::class, $id);
    }

    /**
     * Something that belongs to a project (a deliverable, a file ...): 404 if
     * it does not exist, 403 if it is another project's.
     *
     * @param class-string $modelClass
     */
    protected function findInProject(string $modelClass, int $id, Project $project): BaseEntity
    {
        $record = model($modelClass)->find($id) ?? throw PageNotFoundException::forPageNotFound();

        if ($record->project_id !== $project->id) {
            throw new ForbiddenException();
        }

        return $record;
    }

    // ── Forms ──────────────────────────────────────────────────────

    /**
     * Validation of an amount of money above zero.
     */
    protected const MONEY = 'numeric|greater_than_equal_to[0.01]|less_than[10000000000000]';

    /**
     * Validation of an amount of money that may be zero.
     */
    protected const MONEY_OR_ZERO = 'numeric|greater_than_equal_to[0]|less_than[10000000000000]';

    /**
     * From here on an amount does not fit in the database.
     */
    protected const TOO_MUCH = 1e13;

    /**
     * A form: a pop-up for HTMX, otherwise a page of its own.
     *
     * @param string               $fields the view with the fields
     * @param array<string, mixed> $form   title and action, and maybe method, submit, icon, wide, files (it has uploads)
     * @param array<string, mixed> $data   for the fields
     */
    protected function form(string $fields, array $form, array $data = []): string
    {
        return view(is_htmx() ? 'partials/form_modal' : 'partials/form_page', $data + [
            'fields' => $fields,
            'form'   => $form + ['method' => 'POST', 'submit' => 'Save', 'icon' => 'pencil', 'files' => false, 'danger' => false],
        ]);
    }

    /**
     * Answer a form that has mistakes: show it again.
     *
     * @param Closure(): string $form
     */
    protected function again(Closure $form): ResponseInterface|string
    {
        return is_htmx() ? $form() : redirect()->back()->withInput();
    }

    /**
     * After a pop-up that can be opened on any page: stay on that page. When
     * it was a page of its own, go to $url.
     */
    protected function saved(string $message, string $url): ResponseInterface
    {
        if (is_htmx()) {
            session()->setFlashdata('success', $message);

            return $this->response->setStatusCode(204)->setHeader('HX-Refresh', 'true');
        }

        return redirect()->to($url)->with('success', $message);
    }

    /**
     * The form to cancel a record: it asks why, because the record stays.
     */
    protected function cancelForm(string $title, string $action, string $explanation): string
    {
        return $this->form('partials/_cancel_fields', [
            'title' => $title, 'action' => $action, 'submit' => $title, 'icon' => 'x-circle', 'danger' => true,
        ], ['explanation' => $explanation]);
    }

    /**
     * Why something is cancelled, or null when nothing was filled in.
     */
    protected function cancelReason(): ?string
    {
        return $this->validated(['reason' => ['label' => 'Reason', 'rules' => 'required|max_length[255]']])['reason'] ?? null;
    }

    /**
     * The accounts in use, for a select.
     *
     * @return array<int, string>
     */
    protected function accountOptions(): array
    {
        return array_column(model(AccountModel::class)->select('id, name')->where('organisation_id', $this->org()->id)
            ->where('closed_at', null)->orderBy('id')->asArray()->findAll(), 'name', 'id');
    }

    /**
     * The expense categories, for a select: costs of the work sold apart from
     * the costs of running the business.
     *
     * @return array<string, array<int, string>>
     */
    protected function categoryOptions(): array
    {
        $options = [];

        foreach (model(ExpenseCategoryModel::class)->where('organisation_id', $this->org()->id)
            ->orderBy('is_direct', 'DESC')->orderBy('id')->findAll() as $category) {
            $options[$category->is_direct ? 'For the work you sell' : 'Running the business'][$category->id] = $category->name;
        }

        return $options;
    }

    /**
     * Validate the submitted form. Returns the submitted fields that the rules
     * name, trimmed and with empty ones as null (ready for the database), or
     * null when the form has mistakes. A field that is not on the form is not
     * returned, so that updating a record leaves it as it is.
     *
     * @param array<string, array<string, mixed>|string> $rules
     *
     * @return array<string, mixed>|null
     */
    protected function validated(array $rules): ?array
    {
        $input = array_map(
            static fn (mixed $value): mixed => is_string($value) ? trim($value) : $value,
            array_intersect_key(request_data(), $rules),
        );

        if (! $this->validateData($input + array_fill_keys(array_keys($rules), null), $rules)) {
            return null;
        }

        return array_map(static fn (mixed $value): mixed => $value === '' ? null : $value, $input);
    }

    /**
     * Send the browser to another page. HTMX requests need a header for that:
     * a normal redirect would load the page into the pop-up.
     */
    protected function goTo(string $url, string $message): ResponseInterface
    {
        if (is_htmx()) {
            session()->setFlashdata('success', $message);

            return $this->response->setStatusCode(204)->setHeader('HX-Redirect', $url);
        }

        return redirect()->to($url)->with('success', $message);
    }

    /**
     * Back to the page the user came from, with a message.
     */
    protected function goBack(string $message, string $level = 'success'): ResponseInterface
    {
        return redirect()->back()->with($level, $message);
    }

    // ── The project page ───────────────────────────────────────────

    /**
     * Answer a change to one of the project page's cards. For HTMX the whole
     * page body is rendered again (simple, and always consistent); otherwise
     * go back to the page.
     */
    protected function projectBody(Project $project, string $message, string $level = 'success'): ResponseInterface
    {
        if (! is_htmx()) {
            return $this->goBack($message, $level);
        }

        return $this->response
            ->setHeader('HX-Trigger', (string) json_encode(['flash' => [
                'level'   => $level === 'error' ? 'danger' : $level,
                'message' => $message,
            ]]))
            ->setBody(view('projects/partials/_body', [
                'project'  => model(ProjectModel::class)->find($project->id), // as it is now
                'currency' => $this->org()->currency,
            ]));
    }

    /**
     * Answer a project card form that has mistakes.
     */
    protected function invalidCard(Project $project): ResponseInterface
    {
        if (! is_htmx()) {
            return redirect()->back()->withInput();
        }

        $message = implode(' ', $this->validator->getErrors());
        $this->validator->reset(); // the page is rendered with fresh forms

        return $this->projectBody($project, $message, 'error');
    }
}
