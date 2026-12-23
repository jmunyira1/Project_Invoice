<?php

namespace Tests\Feature;

use App\Libraries\DocumentMessage;
use App\Models\AccountModel;
use App\Models\DocumentModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\AppTestCase;

/**
 * Getting documents to clients: by link, WhatsApp and email.
 *
 * @internal
 */
final class SharingTest extends AppTestCase
{
    public function testPhoneNumbersAreMadeInternationalForWhatsapp(): void
    {
        foreach (['0712 345 678' => '254712345678', '+254 712-345678' => '254712345678', '0110000000' => '254110000000', '712345678' => '254712345678', '00256 700 000000' => '256700000000'] as $written => $number) {
            $this->assertSame($number, DocumentMessage::internationalNumber((string) $written), (string) $written);
        }
        $this->assertNull(DocumentMessage::internationalNumber(null));
        $this->assertNull(DocumentMessage::internationalNumber('see email'));
    }

    public function testWhatsappOpensWithAMessageAndALinkThatWorks(): void
    {
        $owner  = $this->makeOwner($this->makeOrganisation(['name' => 'Jua Kali Web']));
        $client = $this->makeClient($owner->getOrganisation(), ['name' => 'Mary Wambui', 'phone' => '0712345678']);
        $draft  = $this->makeDocument($client, 2500, 0, ['number' => 'INV-9', 'due_date' => '2027-01-15']);
        model(AccountModel::class)->update($this->accountOf($client->organisation_id)->id, ['pay_to' => 'Lipa na M-Pesa Till 123456']);
        $this->makeExpense($client->organisation_id, 1111, ['document_id' => $draft->id, 'title' => 'Secret cost']);
        $this->actingAs($owner);

        $location = $this->send('POST', "documents/{$draft->id}/whatsapp")->response()->getHeaderLine('Location');

        $this->assertStringStartsWith('https://wa.me/254712345678?text=', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('INV-9', $query['text']);
        $this->assertStringContainsString('2,500.00', $query['text']);
        $draft = $this->fresh(DocumentModel::class, $draft);
        $this->assertNotNull($draft->sent_at);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $draft->share_token);
        $this->assertStringContainsString("/d/{$draft->share_token}", $query['text']);

        // The client is not logged in.
        auth()->logout();
        $page = $this->send('GET', "d/{$draft->share_token}");
        $page->assertOK();
        $page->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        foreach (['INV-9', 'Mary Wambui', '2,500.00', 'Lipa na M-Pesa Till 123456', 'Jua Kali Web'] as $text) {
            $page->assertSee($text);
        }
        $this->assertStringNotContainsString('Secret cost', $page->response()->getBody());
        $this->assertStringNotContainsString('1,111', $page->response()->getBody());
        $this->assertStringStartsWith('%PDF-', $this->send('GET', "d/{$draft->share_token}/pdf")->response()->getBody());
    }

    public function testAReminderIsOnlyForAnUnpaidSentInvoice(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeClient($owner->getOrganisation(), ['phone' => '0712345678']), 100, 0, ['due_date' => date('Y-m-d', strtotime('-5 days'))]);
        $this->actingAs($owner);

        $url = $this->send('POST', "documents/{$invoice->id}/whatsapp", ['reminder' => 1])->response()->getHeaderLine('Location');

        $this->assertStringContainsString('reminder', urldecode($url));
        $this->assertNotNull($this->fresh(DocumentModel::class, $invoice)->reminded_at);
    }

    public function testDraftsAndOldLinksDoNotOpen(): void
    {
        $owner = $this->makeOwner();
        $draft = $this->makeDocument($this->makeClient($owner->getOrganisation()), 100, 0, ['share_token' => str_repeat('a', 32)]);
        $this->assertLinkIsDead(str_repeat('a', 32));
        $this->assertLinkIsDead(str_repeat('b', 32));

        model(DocumentModel::class)->update($draft->id, ['sent_at' => date('Y-m-d H:i:s')]);
        $this->send('GET', 'd/' . str_repeat('a', 32))->assertOK();

        $this->actingAs($owner);
        $this->send('POST', "documents/{$draft->id}/link")->assertRedirect();
        $this->assertLinkIsDead(str_repeat('a', 32));
        $this->send('GET', 'd/' . $this->fresh(DocumentModel::class, $draft)->share_token)->assertOK();
    }

    public function testAnEmailHasThePdfAttached(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation(), ['email' => 'client@example.com']);
        $draft  = $this->makeDocument($client, 100, 0, ['number' => 'INV-7']);
        $this->actingAs($owner);
        $this->htmx('GET', "documents/{$draft->id}/email")->assertSee('client@example.com');

        $this->htmx('POST', "documents/{$draft->id}/email", ['to' => 'not an address', 'subject' => 'S', 'message' => 'M'])->assertSee('is-invalid');
        $this->assertNull($this->fresh(DocumentModel::class, $draft)->sent_at);

        $this->htmx('POST', "documents/{$draft->id}/email", ['to' => 'client@example.com', 'subject' => 'Your invoice', 'message' => 'Hello'])->assertStatus(204);

        $this->assertNotNull($this->fresh(DocumentModel::class, $draft)->sent_at);
        $sent = service('email')->archive;
        $this->assertSame([['client@example.com'], 'Hello'], [$sent['recipients'], $sent['body']]);
        $this->assertSame('INV-7.pdf', $sent['attachments'][0]['name'][1]);
        $this->assertStringStartsWith('%PDF-', base64_decode($sent['attachments'][0]['content'], true));
    }

    public function testACancelledDocumentIsNotSentAndSaysSo(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeClient($owner->getOrganisation(), ['phone' => '0712345678', 'email' => 'c@example.com']), 100, 0, ['voided_at' => date('Y-m-d H:i:s'), 'share_token' => str_repeat('c', 32)]);
        $this->actingAs($owner);

        $this->send('POST', "documents/{$invoice->id}/whatsapp")->assertSessionHas('error');
        $this->htmx('POST', "documents/{$invoice->id}/email", ['to' => 'c@example.com', 'subject' => 'S', 'message' => 'M'])->assertSee('It is cancelled');
        $this->send('GET', 'd/' . str_repeat('c', 32))->assertSee('was cancelled');
    }

    public function testTheKraNumberIsRecordedWithItsLink(): void
    {
        $owner   = $this->makeOwner();
        $invoice = $this->makeInvoice($this->makeClient($owner->getOrganisation()), 100);
        $this->actingAs($owner);

        $this->htmx('POST', "documents/{$invoice->id}/etims", ['etims_number' => 'KRASN123/45', 'etims_link' => 'javascript:alert(1)'])->assertSee('must start with https');
        $this->htmx('POST', "documents/{$invoice->id}/etims", ['etims_number' => 'KRASN123/45', 'etims_link' => 'https://etims.kra.go.ke/x?Data=1'])->assertStatus(204);

        $this->seeInDatabase('documents', ['id' => $invoice->id, 'etims_number' => 'KRASN123/45']);
        $this->assertStringStartsWith('%PDF-', $this->send('GET', "documents/{$invoice->id}/pdf")->response()->getBody());
    }

    public function testAStatementListsWhatWasInvoicedAndPaid(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation(), ['name' => 'Kilimo Ltd']);
        $this->makeInvoice($client, 1000, 0, ['number' => 'OLD-1', 'issue_date' => '2026-01-10']);
        $this->makeInvoice($client, 2000, 0, ['number' => 'NEW-1', 'issue_date' => '2026-11-10']);
        $this->makeDocument($client, 5555, 0, ['number' => 'DRAFT-1', 'issue_date' => '2026-11-11']);
        $this->makeInvoice($client, 7777, 0, ['number' => 'GONE-1', 'issue_date' => '2026-11-12', 'voided_at' => '2026-11-13 00:00:00']);
        $payment = $this->pay($client, 1200, ['paid_on' => '2026-11-20', 'reference' => 'QX77']);
        (new \App\Libraries\Settlement())->refund($payment, ['amount' => 100, 'account_id' => $payment->account_id, 'method' => 'mpesa', 'paid_on' => '2026-11-25']);
        $this->actingAs($owner);
        $period = ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30'];

        $page = $this->send('GET', "clients/{$client->id}/statement", $period)->response()->getBody();
        $page = preg_replace('/<div class="[^"]*d-sm-none.*?<\/div>/s', '', $page); // only shown on a phone
        $page = preg_replace('/\s+/', ' ', strip_tags($page));

        $this->assertStringContainsString('Balance brought forward1,000.00 10 Nov 2026 Invoice NEW-1 2,000.00 3,000.00'
            . ' 20 Nov 2026 Payment (M-Pesa, QX77) 1,200.00 1,800.00 25 Nov 2026 Given back (M-Pesa) 100.00 1,900.00 Still to payKES 1,900.00', $page);
        $this->assertStringNotContainsString('DRAFT-1', $page);
        $this->assertStringNotContainsString('GONE-1', $page);
        $this->assertStringStartsWith('%PDF-', $this->send('GET', "clients/{$client->id}/statement/pdf", $period)->response()->getBody());
        $this->seeNumRecords(4, 'documents', []); // the statement itself is not stored
    }

    private function assertLinkIsDead(string $token): void
    {
        try {
            $this->send('GET', "d/{$token}");
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('The link opened.');
    }
}
