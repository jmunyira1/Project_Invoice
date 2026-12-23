<?php

namespace Tests\Feature;

use App\Entities\Organisation;
use App\Libraries\Figures;
use App\Libraries\Period;
use App\Libraries\ReportTable;
use App\Libraries\Settlement;
use App\Libraries\Xlsx;
use App\Models\AccountModel;
use App\Models\AccountMoveModel;
use App\Models\ItemModel;
use CodeIgniter\I18n\Time;
use SimpleXMLElement;
use Tests\Support\AppTestCase;
use ZipArchive;

/**
 * The figures in the reports, and the Excel files.
 *
 * @internal
 */
final class ReportTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow('2026-12-23 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testProfitByMoneyAndByInvoices(): void
    {
        $org    = $this->organisation();
        $client = $this->makeClient($org);
        $mpesa  = $this->accountOf($org->id)->id;

        // 1,000 invoiced in November; 600 paid in December and 100 of it given back.
        $payment = $this->pay($this->makeInvoice($client, 1000, 0, ['issue_date' => '2026-11-20']), 570, ['withheld' => 30, 'paid_on' => '2026-12-05']);
        (new Settlement())->refund($payment, ['amount' => 100, 'account_id' => $mpesa, 'method' => 'mpesa', 'paid_on' => '2026-12-06']);
        $this->makeInvoice($client, 250, 0, ['issue_date' => '2026-12-10']);
        // Goods bought in November, paid in two months; a freelancer with tax kept back.
        $goods = $this->makeExpense($org->id, 300, ['category_id' => $this->categoryOf($org->id, 'Goods bought to resell'), 'incurred_on' => '2026-11-25']);
        $this->payExpense($goods, 100, ['paid_on' => '2026-11-25']);
        $this->payExpense($goods, 200, ['paid_on' => '2026-12-02', 'fee' => 13]);
        $this->payExpense($this->makeExpense($org->id, 50, ['incurred_on' => '2026-12-03']), 45, ['withheld' => 5, 'paid_on' => '2026-12-03']);
        // What does not count: cancelled, and money that is not income or an expense.
        $this->payExpense($this->makeExpense($org->id, 9000, ['incurred_on' => '2026-12-03', 'voided_at' => '2026-12-04 10:00:00']), 9000, ['paid_on' => '2026-12-03', 'voided_at' => '2026-12-04 10:00:00']);
        $this->move($org, 'owner_in', null, $mpesa, 5000);
        $this->move($org, 'owner_out', $mpesa, null, 700);
        $this->move($org, 'transfer', $mpesa, $this->accountOf($org->id, 'bank')->id, 100, 7);
        $this->move($org, 'other_in', null, $mpesa, 40);
        $this->move($org, 'correction', $mpesa, null, 3);

        $figures = new Figures($org);

        $this->assertEquals([
            'income'  => ['Clients' => 500, 'Other income' => 40],
            'direct'  => ['Goods bought to resell' => 200],
            'running' => ['Transport & travel' => 50, 'M-Pesa & bank charges' => 20, 'Missing or found when checking a balance' => 3],
        ], $figures->result('2026-12-01', '2026-12-31'));
        $this->assertSame(267.0, $figures->profit('2026-12-01', '2026-12-31'));
        $this->assertSame(-100.0, $figures->profit('2026-11-01', '2026-11-30'));

        $this->assertEquals([
            'income'  => ['Clients' => 250, 'Other income' => 40],
            'direct'  => [],
            'running' => ['Transport & travel' => 50, 'M-Pesa & bank charges' => 20, 'Missing or found when checking a balance' => 3],
        ], $figures->result('2026-12-01', '2026-12-31', 'invoices'));
        $this->assertSame(700.0, $figures->profit('2026-11-01', '2026-11-30', 'invoices'));

        $this->assertSame(
            ['2026-11' => ['income' => 0.0, 'expenses' => 100.0], '2026-12' => ['income' => 540.0, 'expenses' => 273.0]],
            $figures->byMonth(new Period('2026-11-01', '2026-12-31')),
        );

        [$profit, $other] = $figures->profitTables(new Period('2026-12-01', '2026-12-31'), 'money');
        $this->assertSame(['Profit', 267.0, -100.0], $this->rowOf($profit, 'Profit'));
        $this->assertSame(['Left after the work', 340.0, -100.0], $this->rowOf($profit, 'Left after the work'));
        $this->assertSame(['Money you took out', 700.0, 0.0], $this->rowOf($other, 'Money you took out'));
    }

    /**
     * VAT belongs to KRA: it is not income, and what can be claimed back is
     * not a cost.
     */
    public function testVatIsLeftOutOfTheProfit(): void
    {
        $org    = $this->organisation(['vat_registered' => true]);
        $client = $this->makeClient($org);
        $this->pay($this->makeInvoice($client, 1000, 16), 580, ['paid_on' => '2026-12-05']);        // half of 1,160
        $this->pay($this->makeInvoice($client, 200, 0), 200, ['paid_on' => '2026-12-05']);          // zero-rated
        $advance = $this->pay($this->makeClient($org), 116, ['paid_on' => '2026-12-05']);           // no invoice yet
        $this->payExpense($this->makeExpense($org->id, 232, ['tax_amount' => 32]), 116, ['paid_on' => '2026-12-05']);
        $figures = new Figures($org);

        $this->assertEquals(['Clients' => 500 + 200 + 100 - 200 + 200], $figures->result('2026-12-01', '2026-12-31')['income']);
        $this->assertEquals(['Transport & travel' => 100], $figures->result('2026-12-01', '2026-12-31')['running']);
        $this->assertEquals(['Clients' => 1200], $figures->result('2026-12-01', '2026-12-31', 'invoices')['income']);
        $this->assertEquals(['Transport & travel' => 200], $figures->result('2026-12-01', '2026-12-31', 'invoices')['running']);

        (new Settlement())->refund($advance, ['amount' => 116, 'method' => 'mpesa', 'paid_on' => '2026-12-06']);
        $this->assertEquals(['Clients' => 700], $figures->result('2026-12-01', '2026-12-31')['income']);
    }

    public function testMoneyInAndOut(): void
    {
        $org  = $this->organisation();
        $bank = $this->accountOf($org->id, 'bank');
        model(AccountModel::class)->update($this->accountOf($org->id)->id, ['opening_balance' => 1000]);
        $this->pay($this->makeClient($org), 500, ['paid_on' => '2026-11-15']);
        $this->pay($this->makeClient($org), 300, ['paid_on' => '2026-12-01']);
        $this->move($org, 'transfer', $this->accountOf($org->id)->id, $bank->id, 200, 10);
        $this->payExpense($this->makeExpense($org->id, 40), 40, ['account_id' => $bank->id, 'paid_on' => '2026-12-31']);

        [$accounts, $what] = (new Figures($org))->cashTables(new Period('2026-12-01', '2026-12-31'));

        $this->assertSame(['M-Pesa', 1500.0, 300.0, 210.0, 1590.0], $this->rowOf($accounts, 'M-Pesa'));
        $this->assertSame([$bank->name, 0.0, 200.0, 40.0, 160.0], $this->rowOf($accounts, $bank->name));
        $this->assertSame(['Total', 1500.0, 500.0, 250.0, 1750.0], $this->rowOf($accounts, 'Total'));
        $this->assertSame(['Payment from client', 300.0, null], $this->rowOf($what, 'Payment from client'));
        $this->assertSame(['Total', 300.0, 50.0], $this->rowOf($what, 'Total')); // without the transfer
    }

    public function testWhoOwesWhatAndHowLate(): void
    {
        $org  = $this->organisation();
        $acme = $this->makeClient($org, ['name' => 'Acme']);
        $beta = $this->makeClient($org, ['name' => 'Beta']);
        foreach ([[$acme, 100, '2026-12-23'], [$acme, 20, '2026-12-22'], [$acme, 3, '2026-11-23'], [$beta, 4, '2026-11-22'], [$beta, 5, '2026-09-24'], [$beta, 6, '2026-09-23'], [$beta, 7, '2026-09-22'], [$beta, 8, null]] as [$client, $amount, $due]) {
            $this->makeInvoice($client, $amount, 0, ['issue_date' => '2026-06-01', 'due_date' => $due]);
        }
        $this->makeDocument($acme, 999); // a draft is not owed
        $this->pay($this->makeClient($org, ['name' => 'Gamma']), 50);
        $this->makeExpense($org->id, 70, ['title' => 'Rent', 'due_on' => '2026-12-01']);
        $this->payExpense($this->makeExpense($org->id, 100), 95, ['withheld' => 5]);
        $this->move($org, 'tax_withheld', $this->accountOf($org->id)->id, null, 2);
        $figures = new Figures($org);

        [$all, $list, $credit] = $figures->owedToYouTables();
        // Not late, 1-30 days late, 31-60, 61-90, over 90
        $this->assertSame(['Acme', 100.0, 23.0, null, null, null, 123.0], $this->rowOf($all, 'Acme'));
        $this->assertSame(['Beta', 8.0, null, 4.0, 5.0, 13.0, 30.0], $this->rowOf($all, 'Beta'));
        $this->assertSame(['Total', 108.0, 23.0, 4.0, 5.0, 13.0, 153.0], $this->rowOf($all, 'Total'));
        $this->assertCount(9, $list->rows);
        $this->assertSame(['Total', null, null, null, null, 153.0], $this->rowOf($list, 'Total'));
        $this->assertSame(['Gamma', 50.0], $this->rowOf($credit, 'Gamma'));

        [$all, , $kra] = $figures->youOweTables();
        $this->assertSame(['Total', null, 70.0, null, null, null, 70.0], array_map(static fn ($v) => $v === 0.0 ? null : $v, $this->rowOf($all, 'Total')));
        $this->assertSame(3.0, $kra->rows[0]->cells[1]);
    }

    public function testSalesWithWhatWasMadeOnThem(): void
    {
        $org     = $this->organisation(['vat_registered' => true]);
        $client  = $this->makeClient($org, ['name' => 'Acme']);
        $project = $this->makeProject($org, [], $client);
        $sold    = $this->makeInvoice($project, 1000, 16, ['issue_date' => '2026-12-02']);
        $this->db->table('document_lines')->where('document_id', $sold->id)->update(['name' => 'Laptop', 'quantity' => 2, 'unit_price' => 500, 'unit_cost' => 400]);
        $this->makeInvoice($client, 300, 0, ['issue_date' => '2026-12-03']);
        $this->makeInvoice($client, 5000, 0, ['issue_date' => '2026-12-03', 'voided_at' => '2026-12-04 10:00:00']);
        $this->makeExpense($org->id, 232, ['tax_amount' => 32, 'project_id' => $project->id, 'incurred_on' => '2026-12-02']);
        $this->makeExpense($org->id, 150, ['document_id' => $sold->id, 'incurred_on' => '2026-12-02']);
        $this->makeExpense($org->id, 999, ['incurred_on' => '2026-12-02']); // not for a client
        $started = $this->makeProject($org, [], $this->makeClient($org, ['name' => 'Beta'])); // nothing invoiced yet
        $this->makeExpense($org->id, 50, ['project_id' => $started->id, 'incurred_on' => '2026-12-02']);

        [$clients, $items] = (new Figures($org))->salesTables(new Period('2026-12-01', '2026-12-31'));

        $this->assertEquals(['Acme', 2, 1300, 350, 950, 950 / 1300], $this->rowOf($clients, 'Acme'));
        $this->assertEquals(['Beta', 0, 0, 50, -50, null], $this->rowOf($clients, 'Beta'));
        $this->assertEquals(['Total', 2, 1300, 400, 900, 900 / 1300], $this->rowOf($clients, 'Total'));
        $this->assertEquals(['Laptop', 2, 1000, 800, 200, 0.2], $this->rowOf($items, 'Laptop'));
        $this->assertEquals(['Design', 1, 300, null, null, null], $this->rowOf($items, 'Design'));
    }

    public function testTheTaxSummary(): void
    {
        $org    = $this->organisation(['vat_registered' => true]);
        $client = $this->makeClient($org);
        $this->pay($this->makeInvoice($client, 1000, 16, ['issue_date' => '2026-11-30']), 1110, ['withheld' => 50, 'certificate' => 'WHT-1', 'paid_on' => '2026-12-05']);
        $this->makeInvoice($client, 400, 16, ['issue_date' => '2025-12-31']); // more than 12 months ago
        $this->makeInvoice($client, 200, 16, ['issue_date' => '2026-01-01']);
        $this->makeExpense($org->id, 116, ['tax_amount' => 16, 'etims_number' => 'KRA1', 'incurred_on' => '2026-12-01']);
        $this->makeExpense($org->id, 40, ['incurred_on' => '2026-12-01']);
        $this->move($org, 'tax', $this->accountOf($org->id)->id, null, 25);
        $figures = new Figures($org);

        [$months, $vat, $kept, $kra] = $figures->taxTables(new Period('2026-11-01', '2026-12-31'));

        $this->assertEquals(['Nov 2026', 1000, 0, 0, 0], $this->rowOf($months, 'Nov 2026'));
        $this->assertEquals(['Dec 2026', 0, 1160, 156, 40], $this->rowOf($months, 'Dec 2026'));
        $this->assertEquals(['Dec 2026', 0, 16, -16], $this->rowOf($vat, 'Dec 2026'));
        $this->assertEquals(['Total', 160, 16, 144], $this->rowOf($vat, 'Total'));
        $this->assertEquals(['2026-12-05', $client->name, 'WHT-1', 1110, 50], $kept->rows[0]->cells);
        $this->assertEquals(['Tax you paid for the business', 25], $kra->rows[0]->cells);
        $this->assertSame(1200.0, $figures->invoicedInTwelveMonths());
    }

    /**
     * Every report renders, and its Excel file holds the same figures.
     */
    public function testEveryReportAsAPageAndAsAnExcelFile(): void
    {
        $owner  = $this->makeOwner($this->organisation(['name' => 'Amani & Co', 'vat_registered' => true]));
        $org    = $owner->getOrganisation();
        $client = $this->makeClient($org, ['name' => '=1+1 "Q&A" <b>']);
        $this->pay($this->makeInvoice($client, 1234.5, 0, ['due_date' => '2026-12-01', 'issue_date' => '2026-12-01']), 200, ['withheld' => 10, 'paid_on' => '2026-12-05']);
        $this->makeExpense($org->id, 77, ['incurred_on' => '2026-12-05']);
        $this->actingAs($owner);

        foreach (['profit', 'money', 'sales', 'owed-to-you', 'you-owe', 'tax'] as $name) {
            $page = $this->send('GET', "reports/{$name}", ['period' => 'this_year']);
            $page->assertOK();
            $this->assertStringContainsString('</html>', $page->response()->getBody(), $name);

            $file = $this->send('GET', "reports/{$name}/excel", ['period' => 'this_year'])->response();
            $this->assertStringContainsString('filename="Amani-Co-', $file->getHeaderLine('Content-Disposition'));
            $this->assertNotSame([], $this->sheets($file->getBody()), $name);
        }

        $page = $this->send('GET', 'reports/owed-to-you')->response()->getBody();
        $this->assertStringContainsString('=1+1 &quot;Q&amp;A&quot; &lt;b&gt;', $page);
        $sheets = $this->sheets($this->send('GET', 'reports/owed-to-you/excel')->response()->getBody());
        $this->assertSame(['=1+1 "Q&A" <b>', '1024.5', '1024.5'], array_values(array_filter($sheets['In all'][1], static fn ($v): bool => $v !== '')));

        $this->send('GET', 'reports/profit', ['period' => 'this_year', 'by' => 'invoices'])->assertSee('1,234.50');
        $this->send('GET', 'reports')->assertSee('All your records in one Excel file');
    }

    public function testAllRecordsCanBeTakenOut(): void
    {
        $owner  = $this->makeOwner($this->organisation());
        $org    = $owner->getOrganisation();
        $client = $this->makeClient($org, ['name' => 'Acme']);
        $old    = $this->makeInvoice($client, 100, 0, ['number' => 'INV-OLD', 'issue_date' => '2025-03-01']);
        $this->makeInvoice($client, 200, 0, ['number' => 'INV-NEW', 'issue_date' => '2026-12-01']);
        $this->pay($old, 100, ['paid_on' => '2026-12-02', 'reference' => 'QX1']);
        (new Settlement())->cancelDocument($old, 'Wrong client');
        $this->payExpense($this->makeExpense($org->id, 77, ['title' => 'Fuel', 'incurred_on' => '2026-12-05']), 77, ['paid_on' => '2026-12-05']);
        $this->move($org, 'owner_out', $this->accountOf($org->id)->id, null, 10);
        model(ItemModel::class)->insert(['organisation_id' => $org->id, 'type' => 'product', 'name' => 'Laptop', 'unit_price' => 900]);
        $this->makeInvoice($this->makeClient($this->makeOrganisation(), ['name' => 'Not ours']), 1, 0, ['number' => 'INV-THEIRS']);
        $this->actingAs($owner);

        $file   = $this->send('GET', 'reports/export')->response()->getBody();
        $sheets = $this->sheets($file);

        $this->assertSame(['INV-OLD', 'INV-NEW'], array_column(array_slice($sheets['Documents'], 1), 0));
        $this->assertContains('Wrong client', $sheets['Documents'][1]);
        $this->assertContains('QX1', $sheets['Payments'][1]);
        $this->assertContains('Fuel', $sheets['Payments for expenses'][1]);
        $this->assertContains('Money I took out', $sheets['Money moved'][1]);
        $this->assertContains('Laptop', $sheets['Products and services'][1]);
        $this->assertStringNotContainsString('heirs', json_encode($sheets));
        $this->assertStringNotContainsString('Not ours', json_encode($sheets));

        // The book of M-Pesa: starting balance, then 100 in, 77 out, 10 out.
        $mpesa = array_values(array_filter($sheets['Account entries'], static fn (array $row): bool => $row[0] === 'M-Pesa'));
        $this->assertSame(['0', '100', '23', '13'], array_column($mpesa, 7));

        $year = $this->sheets($this->send('GET', 'reports/export', ['period' => 'this_year'])->response()->getBody());
        $this->assertSame(['INV-NEW'], array_column(array_slice($year['Documents'], 1), 0));
    }

    public function testAwkwardTextsAreSafeInExcel(): void
    {
        $table = (new ReportTable('A/B: [test]*', ['Text' => 'text', 'Money' => 'money', 'Day' => 'date', 'Part' => 'percent']))
            ->row(["Bell\x07 & \"line\"\nbreak", -5, '2026-12-23', 0.125])
            ->row([null, null, null, null]);

        $sheets = $this->sheets(Xlsx::fromTables([$table, new ReportTable('a/b: [TEST]*', ['X' => 'text'])]));

        $this->assertSame(['A B   test', 'a b   TEST 2'], array_keys($sheets));
        $this->assertSame(["Bell & \"line\"\nbreak", '-5', '46379', '0.125'], $sheets['A B   test'][1]);
    }

    // ── Helpers ────────────────────────────────────────────────────

    /**
     * An organisation whose accounts exist since 2025.
     */
    private function organisation(array $attributes = []): Organisation
    {
        $org = $this->makeOrganisation($attributes);
        model(AccountModel::class)->where('organisation_id', $org->id)->set('opened_on', '2025-01-01')->update();

        return $org;
    }

    private function move(Organisation $org, string $type, ?int $from, ?int $to, float $amount, float $fee = 0): void
    {
        model(AccountMoveModel::class)->insert([
            'organisation_id' => $org->id, 'type' => $type, 'from_account_id' => $from, 'to_account_id' => $to,
            'amount'          => $amount, 'fee' => $fee, 'moved_on' => '2026-12-15',
        ]);
    }

    /**
     * @return list<mixed>
     */
    private function rowOf(ReportTable $table, string $first): array
    {
        foreach (array_reverse($table->rows) as $row) {
            if ($row->cells[0] === $first) {
                return $row->cells;
            }
        }

        $this->fail("No row {$first} in {$table->title}: " . json_encode(array_map(static fn (object $row): array => $row->cells, $table->rows)));
    }

    /**
     * What an Excel file holds, as texts: sheet => rows => cells.
     *
     * @return array<string, list<list<string>>>
     */
    private function sheets(string $file): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($path, $file);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $sheets = [];

        foreach ((new SimpleXMLElement($zip->getFromName('xl/workbook.xml')))->sheets->sheet as $i => $sheet) {
            $rows = [];
            $xml  = new SimpleXMLElement($zip->getFromName('xl/worksheets/sheet' . (int) $sheet['sheetId'] . '.xml'));
            foreach ($xml->sheetData->row as $row) {
                $cells = array_fill(0, count($xml->cols->col), '');
                foreach ($row->c as $cell) {
                    $cells[ord((string) $cell['r']) - 65] = (string) ($cell->v ?? '') . (string) ($cell->is->t ?? '');
                    $this->assertFalse(isset($cell->f), 'No cell is a formula.');
                }
                $rows[] = $cells;
            }
            $sheets[(string) $sheet['name']] = $rows;
        }
        $zip->close();
        unlink($path);

        return $sheets;
    }
}
