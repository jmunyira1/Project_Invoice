<?php

/**
 * Helpers used across the app's controllers and views.
 */

use App\Entities\Organisation;
use CodeIgniter\Entity\Entity;
use CodeIgniter\I18n\Time;

if (! function_exists('route')) {
    /**
     * URL of a named route. Parameters may be ids or entities; string keys
     * become the query string:
     *
     *   route('clients.show', $client)
     *   route('projects.files.download', [$project, $file])
     *   route('projects.create', ['client_id' => 5])   // .../create?client_id=5
     */
    function route(string $name, mixed $params = []): string
    {
        $args  = [];
        $query = [];

        foreach (is_array($params) ? $params : [$params] as $key => $value) {
            $value = $value instanceof Entity ? $value->id : $value;

            if (is_int($key)) {
                $args[] = $value;
            } else {
                $query[$key] = $value;
            }
        }

        $url = url_to($name, ...$args);

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }
}

if (! function_exists('route_is')) {
    /**
     * Is the current request for one of these named routes ('clients.*')?
     */
    function route_is(string ...$patterns): bool
    {
        $name = service('router')->getMatchedRouteOptions()['as'] ?? '';

        foreach ($patterns as $pattern) {
            if (fnmatch($pattern, $name)) {
                return true;
            }
        }

        return false;
    }
}

if (! function_exists('back_url')) {
    /**
     * The page before this one. After a reload that is this page itself, and
     * then "Back" goes to $fallback.
     */
    function back_url(string $fallback): string
    {
        $previous = previous_url();

        return strtok($previous, '?') === current_url() ? $fallback : $previous;
    }
}

if (! function_exists('current_org')) {
    /**
     * The organisation of the logged-in user.
     */
    function current_org(): ?Organisation
    {
        return auth()->user()?->getOrganisation();
    }
}

if (! function_exists('app_name')) {
    function app_name(): string
    {
        return (string) config('Site')->name;
    }
}

if (! function_exists('org_name')) {
    /**
     * The organisation's name, or the app's when nobody is logged in.
     */
    function org_name(): string
    {
        return current_org()?->name ?? app_name();
    }
}

if (! function_exists('is_htmx')) {
    /**
     * Was this request sent by HTMX (expects a page fragment, not a page)?
     */
    function is_htmx(): bool
    {
        return service('request')->hasHeader('HX-Request');
    }
}

// ── Amounts and dates ───────────────────────────────────────────────

if (! function_exists('money')) {
    /**
     * "KES 1,234.50", ready to print. Without a currency it is the
     * organisation's.
     */
    function money(float|int|string|null $amount, ?string $currency = null): string
    {
        return esc($currency ?? current_org()?->currency ?? '') . ' ' . number_format((float) $amount, 2);
    }
}

if (! function_exists('plain_number')) {
    /**
     * A number without needless zeros: 2, 1.5, 0.25.
     */
    function plain_number(float|int|string|null $number): string
    {
        return rtrim(rtrim(number_format((float) $number, 2), '0'), '.');
    }
}

if (! function_exists('nice_date')) {
    /**
     * "5 Dec 2026", or a dash when there is no date.
     */
    function nice_date(Time|string|null $date): string
    {
        return match (true) {
            $date === null || $date === '' => '—',
            is_string($date)               => Time::parse($date)->format('j M Y'),
            default                        => $date->format('j M Y'),
        };
    }
}

if (! function_exists('is_sensible_date')) {
    /**
     * A date as a browser sends it (2026-12-23), in this century.
     */
    function is_sensible_date(mixed $value): bool
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

        return $date !== false && $date->format('Y-m-d') === $value && $value >= '2000-01-01' && $value <= '2099-12-31';
    }
}

if (! function_exists('is_past')) {
    /**
     * Is this date before today? What is due today is not late yet.
     */
    function is_past(Time|string|null $date): bool
    {
        if ($date === null || $date === '') {
            return false;
        }

        return substr((string) $date, 0, 10) < Time::today()->toDateString();
    }
}

// ── Forms ───────────────────────────────────────────────────────────

if (! function_exists('request_data')) {
    /**
     * The submitted form fields, whatever the HTTP verb: PHP itself only
     * parses the body of a POST, not of the PATCH and DELETE that HTMX sends.
     *
     * @return array<string, mixed>
     */
    function request_data(): array
    {
        $request = service('request');

        if ($request->is('get')) {
            return [];
        }

        return ($request->getPost() ?? []) ?: $request->getRawInput();
    }
}

if (! function_exists('field_value')) {
    /**
     * What a form field should show: what the user submitted if the form is
     * shown again because of a mistake, otherwise the default.
     */
    function field_value(string $field, mixed $default = null): mixed
    {
        // Shown again within the same request (HTMX pop-up forms).
        if (service('validation')->getErrors() !== []) {
            $data = request_data();

            if (array_key_exists($field, $data)) {
                return $data[$field];
            }
        }

        // Shown again after a redirect.
        return service('request')->getOldInput($field) ?? $default;
    }
}

if (! function_exists('field_error')) {
    /**
     * The validation message for a field, if it has one.
     */
    function field_error(string $field): ?string
    {
        return validation_errors()[$field] ?? null;
    }
}

if (! function_exists('invalid')) {
    /**
     * The Bootstrap class that marks a field as wrong, to put after its others.
     */
    function invalid(string $field): string
    {
        return field_error($field) === null ? '' : ' is-invalid';
    }
}

if (! function_exists('error_feedback')) {
    /**
     * The validation message for a field, as HTML, or nothing.
     */
    function error_feedback(string $field, string $class = 'invalid-feedback'): string
    {
        $message = field_error($field);

        return $message === null ? '' : '<div class="' . esc($class, 'attr') . '">' . esc($message) . '</div>';
    }
}

if (! function_exists('field')) {
    /**
     * A form field with its label, hint and validation message.
     *
     * Types: text, money, number, date, email, tel, textarea, select,
     * checkbox, file. Options: required, options (select: value => label, or
     * group => [value => label]), hint, placeholder, col (grid class), rows,
     * empty (select: label of the empty choice), attributes (as HTML).
     *
     * @param array<string, mixed> $options
     */
    function field(string $type, string $name, string $label, mixed $value = null, array $options = []): string
    {
        return view('partials/field', [
            'type'  => $type,
            'name'  => $name,
            'label' => $label,
            'value' => field_value($name, $value instanceof Time ? $value->toDateString() : $value),
            'o'     => $options + [
                'required' => false, 'options' => [], 'hint' => null, 'placeholder' => '', 'col' => 'col-md-6',
                'rows'     => 3, 'empty' => null, 'attributes' => '',
            ],
        ], ['saveData' => false]);
    }
}

// ── Links and buttons ───────────────────────────────────────────────

if (! function_exists('icon')) {
    /**
     * A Bootstrap icon, with some room for the text after it.
     */
    function icon(string $name, string $class = 'me-1'): string
    {
        return '<i class="bi bi-' . esc($name, 'attr') . ' ' . esc($class, 'attr') . '"></i>';
    }
}

if (! function_exists('modal_link')) {
    /**
     * A link to a form that opens as a pop-up (as a page of its own without
     * JavaScript). Without a text it is only an icon, and $title says what it
     * does.
     */
    function modal_link(string $url, string $text, string $class = 'btn btn-primary btn-sm', string $icon = '', string $title = ''): string
    {
        return '<a href="' . esc($url) . '" hx-get="' . esc($url) . '" hx-target="#app-modal-content" class="' . esc($class) . '"'
            . ($title === '' ? '' : ' title="' . esc($title) . '" aria-label="' . esc($title) . '"') . '>'
            . ($icon === '' ? '' : icon($icon, $text === '' ? '' : 'me-1')) . esc($text) . '</a>';
    }
}

if (! function_exists('post_button')) {
    /**
     * A button that changes something: a small form, because a link must not.
     *
     * @param array<string, scalar> $fields what to send along
     */
    function post_button(string $url, string $text, string $class = 'btn btn-light btn-sm', string $icon = '', string $method = 'POST', string $confirm = '', array $fields = [], string $title = ''): string
    {
        $hidden = csrf_field() . ($method === 'POST' ? '' : '<input type="hidden" name="_method" value="' . esc($method) . '">');

        foreach ($fields as $name => $value) {
            $hidden .= '<input type="hidden" name="' . esc($name) . '" value="' . esc((string) $value) . '">';
        }

        return '<form method="POST" action="' . esc($url) . '" class="d-inline"'
            . ($confirm === '' ? '' : ' data-confirm="' . esc($confirm) . '" onsubmit="return confirm(this.dataset.confirm)"') . '>' . $hidden
            . '<button type="submit" class="' . esc($class) . '"' . ($title === '' ? '' : ' title="' . esc($title) . '" aria-label="' . esc($title) . '"') . '>'
            . ($icon === '' ? '' : icon($icon, $text === '' ? '' : 'me-1')) . esc($text) . '</button></form>';
    }
}

// ── Files ───────────────────────────────────────────────────────────

if (! function_exists('upload_path')) {
    /**
     * Where a publicly visible upload (a logo) is on disk.
     */
    function upload_path(string $path = ''): string
    {
        return FCPATH . 'uploads/' . ltrim($path, '/');
    }
}

if (! function_exists('upload_url')) {
    /**
     * The URL of a publicly visible upload (a logo).
     */
    function upload_url(string $path): string
    {
        return base_url('uploads/' . ltrim($path, '/'));
    }
}

if (! function_exists('private_path')) {
    /**
     * Where a private file is on disk (project files, generated PDFs). These
     * are never reachable by URL: a controller checks access and sends them.
     */
    function private_path(string $path = ''): string
    {
        return WRITEPATH . 'uploads/' . ltrim($path, '/');
    }
}

// ── Frontend assets ─────────────────────────────────────────────────

if (! function_exists('vite_tags')) {
    /**
     * The CSS and JS tags for the assets Vite builds from resources/.
     * `npm run dev` leaves its address in public/hot; otherwise the built
     * files listed in public/build/manifest.json are used.
     */
    function vite_tags(): string
    {
        $entry = 'resources/js/app.js'; // it imports resources/css/app.css
        $hot   = FCPATH . 'hot';

        if (ENVIRONMENT !== 'production' && is_file($hot)) {
            $server = rtrim(trim((string) file_get_contents($hot)), '/');

            return '<script type="module" src="' . esc($server) . '/@vite/client"></script>' . "\n"
                . '    <script type="module" src="' . esc($server) . '/' . $entry . '"></script>';
        }

        $manifest = FCPATH . 'build/manifest.json';

        if (! is_file($manifest)) {
            // The tests do not need a build.
            if (ENVIRONMENT === 'testing') {
                return '';
            }

            throw new RuntimeException('The frontend has not been built. Run "npm install" and "npm run build".');
        }

        $chunk = json_decode((string) file_get_contents($manifest), true)[$entry];
        $tags  = [];

        foreach ($chunk['css'] ?? [] as $css) {
            $tags[] = '<link rel="stylesheet" href="' . base_url('build/' . $css) . '">';
        }
        $tags[] = '<script type="module" src="' . base_url('build/' . $chunk['file']) . '"></script>';

        return implode("\n    ", $tags);
    }
}
