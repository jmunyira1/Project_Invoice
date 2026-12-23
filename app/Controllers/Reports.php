<?php

namespace App\Controllers;

use App\Libraries\DataExport;
use App\Libraries\Figures;
use App\Libraries\Period;
use App\Libraries\ReportTable;
use App\Libraries\Xlsx;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Reports, on the page and as Excel files. Owners only.
 */
class Reports extends BaseController
{
    /**
     * Name in the URL => title, what it shows, icon, and the period it opens
     * with (null: it is about today).
     */
    public const ALL = [
        'profit'      => ['Profit', 'What came in, what it cost, and what is left', 'graph-up-arrow', 'this_month'],
        'money'       => ['Money in and out', 'What went through M-Pesa, the bank and cash', 'arrow-left-right', 'this_month'],
        'sales'       => ['Sales', 'What you sold, to whom, and what you made on it', 'bag-check', 'this_year'],
        'owed-to-you' => ['Who owes you', 'Unpaid invoices, and how late they are', 'person-exclamation', null],
        'you-owe'     => ['What you owe', 'Bills to pay, and tax to pass on to KRA', 'receipt', null],
        'tax'         => ['Tax summary', 'The figures for your tax returns', 'bank', 'this_year'],
    ];

    /**
     * VAT registration is needed from this much in 12 months.
     */
    private const VAT_LIMIT = 5000000;

    public function index(): string
    {
        return view('reports/index', ['reports' => self::ALL]);
    }

    public function show(string $name): string
    {
        [$title, , , $default] = self::ALL[$name] ?? throw PageNotFoundException::forPageNotFound();

        $period  = $this->period($default);
        $figures = new Figures($this->org());

        return view('reports/show', [
            'name'    => $name,
            'title'   => $title,
            'period'  => $default === null ? null : $period,
            'by'      => $name === 'profit' ? $this->by() : null,
            'tables'  => $this->tables($name, $period),
            'months'  => $name === 'profit' && count($period->months()) > 1 ? $figures->byMonth($period, $this->by()) : null,
            'notices' => $name === 'tax' ? $this->taxNotices($figures) : [],
            'query'   => ($default === null ? [] : $period->query()) + ($name === 'profit' ? ['by' => $this->by()] : []),
        ]);
    }

    public function excel(string $name): ResponseInterface
    {
        [$title, , , $default] = self::ALL[$name] ?? throw PageNotFoundException::forPageNotFound();
        $period = $this->period($default);

        return $this->file($title . ' ' . ($default === null ? nice_date(Time::today()) : $period->label()), $this->tables($name, $period));
    }

    /**
     * All records: ?period= as for a report, or everything without it.
     */
    public function export(): ResponseInterface
    {
        $everything = (string) $this->request->getGet('period') === '';
        $period     = $everything ? new Period('1900-01-01', '2999-12-31') : Period::fromRequest('this_year');

        return $this->file('All records ' . ($everything ? nice_date(Time::today()) : $period->label()), (new DataExport($this->org(), $period))->tables());
    }

    /**
     * @return list<ReportTable>
     */
    private function tables(string $name, Period $period): array
    {
        $figures = new Figures($this->org());

        return match ($name) {
            'profit'      => $figures->profitTables($period, $this->by()),
            'money'       => $figures->cashTables($period),
            'sales'       => $figures->salesTables($period),
            'owed-to-you' => $figures->owedToYouTables(),
            'you-owe'     => $figures->youOweTables(),
            'tax'         => $figures->taxTables($period),
        };
    }

    /**
     * @return list<string>
     */
    private function taxNotices(Figures $figures): array
    {
        $org     = $this->org();
        $notices = ['These are your figures, not a tax calculation. Which taxes you pay, and how much, is up to KRA’s current rules.'];

        if (! $org->vat_registered && $org->currency === 'KES') {
            $year      = $figures->invoicedInTwelveMonths();
            $notices[] = 'In the last 12 months you invoiced ' . money($year) . '. A business that sells for ' . money(self::VAT_LIMIT)
                . ' or more in 12 months has to register for VAT' . ($year >= self::VAT_LIMIT ? ': talk to KRA or an accountant now.' : '.');
        }

        return $notices;
    }

    private function period(?string $default): Period
    {
        return Period::fromRequest($default ?? 'this_month');
    }

    /**
     * Profit by money that moved, or by invoices.
     */
    private function by(): string
    {
        return $this->request->getGet('by') === 'invoices' ? 'invoices' : 'money';
    }

    /**
     * @param list<ReportTable> $tables
     */
    private function file(string $name, array $tables): ResponseInterface
    {
        $file = trim(preg_replace('/[^A-Za-z0-9]+/', '-', "{$this->org()->name} {$name}"), '-') . '.xlsx';

        return $this->response
            ->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '')
            ->setHeader('Content-Disposition', "attachment; filename=\"{$file}\"")
            ->setBody(Xlsx::fromTables($tables));
    }
}
