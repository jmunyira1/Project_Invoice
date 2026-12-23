<?php

namespace App\Controllers;

use App\Entities\Document;
use App\Libraries\DocumentMessage;
use App\Libraries\DocumentPdf;
use App\Libraries\DocumentWriter;
use App\Models\DocumentModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Getting a document to the client. However that happens, it then counts as
 * sent.
 */
class DocumentSending extends BaseController
{
    /**
     * It was given to the client in some other way: printed, or the PDF shared
     * from the phone.
     */
    public function markSent(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);
        $message  = $this->send($document);

        return is_htmx() ? $this->saved($message, route('documents.show', $document)) : $this->goBack($message);
    }

    /**
     * It was marked as sent by mistake.
     */
    public function backToDraft(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        if ($document->voided_at !== null || $document->type === 'receipt' || $document->total_paid > 0
            || $document->etims_number !== null || $document->accepted !== null) {
            return $this->goBack('It is already paid, answered, cancelled or known to KRA, so it cannot be a draft again.', 'error');
        }

        model(DocumentModel::class)->update($document->id, ['sent_at' => null, 'reminded_at' => null]);

        return $this->goBack("{$document->type_label} {$document->number} is a draft again. You can change it now.");
    }

    /**
     * Open WhatsApp with a message and the link, ready to send.
     */
    public function whatsapp(int $id): ResponseInterface
    {
        $document = $this->findDocument($id);

        if ($document->voided_at !== null) {
            return $this->goBack('It is cancelled, so it cannot be sent.', 'error');
        }

        $reminder = $this->isReminder($document);
        $this->send($document, $reminder);
        $url = DocumentMessage::whatsappUrl($document->client->phone, DocumentMessage::text($document, $reminder));

        return redirect()->to($url);
    }

    public function email(int $id): string
    {
        $document = $this->findDocument($id);
        $reminder = $this->isReminder($document);

        return $this->form('documents/_email_form', [
            'title'  => ($reminder ? 'Remind by Email' : 'Send by Email'),
            'action' => route('documents.email.send', $document),
            'submit' => 'Send',
            'icon'   => 'envelope',
        ], ['document' => $document, 'reminder' => $reminder]);
    }

    public function sendEmail(int $id): ResponseInterface|string
    {
        $document = $this->findDocument($id);
        $reminder = $this->isReminder($document);
        $data     = $this->validated([
            'to'      => ['label' => 'To', 'rules' => 'required|valid_emails|max_length[500]'],
            'subject' => 'required|max_length[200]',
            'message' => 'required|max_length[5000]',
        ]);

        if ($data !== null && $document->voided_at !== null) {
            $this->validator->setError('to', 'It is cancelled, so it cannot be sent.');
            $data = null;
        }

        if ($data === null) {
            return $this->again(fn () => $this->email($id));
        }

        // Being sent, it is no longer a draft: the PDF must say what was paid.
        $db = db_connect();
        $db->transStart();
        $this->send($document, $reminder);
        $sent = $this->deliver($document, $data);
        $sent ? $db->transComplete() : $db->transRollback();

        if (! $sent) {
            $this->validator->setError('to', 'The email could not be sent. Check the address, and the email settings of the server.');

            return $this->again(fn () => $this->email($id));
        }

        return $this->saved(config('Email')->protocol === 'log'
            ? 'Sending email is switched off on this server, so it was only written to the log.'
            : "Sent to {$data['to']}.", route('documents.show', $document));
    }

    /**
     * Make a new link, so that the old one no longer works.
     */
    public function newLink(int $id): ResponseInterface
    {
        DocumentMessage::newLink($this->findDocument($id));

        return $this->goBack('The old link no longer works.');
    }

    /**
     * Mark it as sent, or as reminded. Returns what to tell the user.
     */
    private function send(Document $document, bool $reminder = false): string
    {
        $credit = (new DocumentWriter($this->org()))->send($document);

        if ($reminder) {
            model(DocumentModel::class)->update($document->id, ['reminded_at' => Time::now()->toDateTimeString()]);
        }

        return "{$document->type_label} {$document->number} is marked as sent."
            . ($credit > 0 ? ' ' . money($credit) . ' of their credit was used for it.' : '');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function deliver(Document $document, array $data): bool
    {
        $org  = $this->org();
        $mail = service('email');
        $mail->clear(true);
        $mail->setMailType('text');
        $mail->setFrom(config('Email')->fromEmail, $org->name);

        if ($org->email) {
            $mail->setReplyTo($org->email, $org->name);
        }

        $mail->setTo($data['to'])->setSubject($data['subject'])->setMessage($data['message']);
        $mail->attach(DocumentPdf::render($document), 'attachment', DocumentPdf::fileName($document), 'application/pdf');
        $sent = $mail->send(false);

        if (! $sent) {
            log_message('error', 'Email not sent: ' . strip_tags($mail->printDebugger(['headers'])));
        }

        $mail->clear(true);

        return $sent;
    }

    /**
     * Only an unpaid invoice that was sent before can be reminded of.
     */
    private function isReminder(Document $document): bool
    {
        $asked = request_data()['reminder'] ?? $this->request->getGet('reminder');

        return (bool) $asked && $document->type === 'invoice' && $document->sent_at !== null && $document->balance > 0;
    }

    private function findDocument(int $id): Document
    {
        return $this->findOwned(DocumentModel::class, $id);
    }
}
