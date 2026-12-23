<?php

namespace App\Libraries;

/**
 * A table of a report. It is shown on the page and written to Excel from the
 * same rows, so that both always agree.
 */
class ReportTable
{
    /**
     * @var list<object{cells: list<mixed>, kind: string, url: string|null, linked: int}> kind: '', 'heading', 'total' or 'strong'
     */
    public array $rows = [];

    /**
     * @param array<string, string> $columns label => text, money, number, percent or date
     */
    public function __construct(
        public readonly string $title,
        public readonly array $columns,
        public readonly ?string $note = null,
    ) {
    }

    /**
     * @param list<mixed> $cells
     * @param string|null $url    a page about it
     * @param int         $linked the cell that links to that page
     */
    public function row(array $cells, ?string $url = null, int $linked = 0): static
    {
        return $this->add($cells, '', $url, $linked);
    }

    public function heading(string $text): static
    {
        return $this->add([$text], 'heading');
    }

    /**
     * @param list<mixed> $cells
     */
    public function total(array $cells, bool $strong = false): static
    {
        return $this->add($cells, $strong ? 'strong' : 'total');
    }

    /**
     * Close with a row that adds up the columns with money and numbers, or
     * only the named ones.
     *
     * @param list<string>|null $only
     */
    public function totals(string $label, ?array $only = null): static
    {
        if ($this->rows === []) {
            return $this;
        }

        $cells = [];
        foreach (array_keys($this->columns) as $i => $name) {
            $adds    = $only === null ? in_array($this->columns[$name], ['money', 'number'], true) : in_array($name, $only, true);
            $cells[] = match (true) {
                $i === 0 => $label,
                $adds    => round(array_sum(array_map(static fn (object $row): float => (float) ($row->cells[$i] ?? 0), $this->rows)), 2),
                default  => null,
            };
        }

        return $this->add($cells, 'total');
    }

    /**
     * The types of a row's cells. The first cell of a total is its label.
     *
     * @return list<string>
     */
    public function types(object $row): array
    {
        $types = array_values($this->columns);

        return $row->kind === '' ? $types : ['text', ...array_slice($types, 1)];
    }

    /**
     * @param list<mixed> $cells
     */
    private function add(array $cells, string $kind, ?string $url = null, int $linked = 0): static
    {
        $this->rows[] = (object) ['cells' => $cells, 'kind' => $kind, 'url' => $url, 'linked' => $linked];

        return $this;
    }
}
