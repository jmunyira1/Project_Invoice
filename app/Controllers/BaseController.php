<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Organisation;
use App\Entities\Project;
use App\Entities\User;
use App\Exceptions\ForbiddenException;
use App\Models\ProjectModel;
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
     * Answer a form that has mistakes: a pop-up form is shown again in place,
     * a normal form goes back to its page.
     *
     * @param array<string, mixed> $data for the pop-up's view
     */
    protected function invalidForm(string $modalView, array $data = []): ResponseInterface|string
    {
        return is_htmx() ? view($modalView, $data) : redirect()->back()->withInput();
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
