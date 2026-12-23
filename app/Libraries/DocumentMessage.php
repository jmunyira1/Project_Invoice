<?php

namespace App\Libraries;

use App\Entities\Document;
use App\Models\DocumentModel;

/**
 * The words that go with a document when it is sent, and its link.
 */
class DocumentMessage
{
    public static function subject(Document $document, bool $reminder = false): string
    {
        return ($reminder ? 'Reminder: ' : '') . "{$document->type_label} {$document->number} from {$document->organisation->name}";
    }

    /**
     * @param bool $attached the PDF comes with it, so the text need not link to it first
     */
    public static function text(Document $document, bool $reminder = false, bool $attached = false): string
    {
        $what  = strtolower($document->type_label) . ' ' . $document->number;
        $total = self::amount($document, $document->total);
        $due   = $document->due_date === null ? null : nice_date($document->due_date);
        $here  = $attached ? 'Attached is' : 'Here is';

        $first = match (true) {
            $reminder => "This is a friendly reminder that {$what} "
                . ($due === null ? 'is not paid yet.' : (is_past($document->due_date) ? "was due on {$due}." : "is due on {$due}."))
                . ' Still to pay: ' . self::amount($document, $document->balance) . '.',
            $document->type === 'invoice' && $document->balance <= 0 => "{$here} {$what} for {$total}. It is fully paid, thank you.",
            $document->type === 'invoice'                            => "{$here} {$what} for {$total}" . ($document->total_paid > 0 ? ', of which ' . self::amount($document, $document->balance) . ' is still to pay' : '') . ($due === null ? '.' : ", due on {$due}."),
            $document->type === 'quote'                              => "{$here} our {$what} for {$total}" . ($due === null ? '.' : ", valid until {$due}.") . ' Tell us if you want to go ahead or have any questions.',
            $document->type === 'receipt'                            => 'Thank you for your payment of ' . self::amount($document, $document->amount) . ". {$here} {$what}.",
            default                                                  => "{$here} {$what}.",
        };

        $payTo = $document->type === 'invoice' && $document->balance > 0
            ? implode("\n\n", array_map(static fn ($account): string => $account->pay_to, $document->organisation->pay_to_accounts))
            : '';

        return implode("\n\n", array_filter([
            "Hello {$document->client->name},",
            $first,
            ($attached ? 'You can also see it here: ' : 'See or download it here: ') . self::link($document),
            $payTo === '' ? null : "How to pay:\n{$payTo}",
            "Thank you,\n{$document->organisation->name}",
        ]));
    }

    /**
     * The address where the client can see the document without logging in. It
     * cannot be guessed; whoever has it can open the document.
     */
    public static function link(Document $document): string
    {
        if ($document->share_token === null) {
            self::newLink($document);
        }

        return route('share.show', $document->share_token);
    }

    /**
     * Give it a new address. The old one stops working.
     */
    public static function newLink(Document $document): void
    {
        $document->share_token = bin2hex(random_bytes(16));
        model(DocumentModel::class)->update($document->id, ['share_token' => $document->share_token]);
    }

    /**
     * Opens WhatsApp with a message to this number that is ready to send.
     * Without a usable number, WhatsApp asks who to send it to.
     */
    public static function whatsappUrl(?string $phone, string $text): string
    {
        return 'https://wa.me/' . (self::internationalNumber($phone) ?? '') . '?text=' . rawurlencode($text);
    }

    /**
     * 0712 345 678, 712345678 and +254 712 345678 are all 254712345678. Null
     * when it is not clear what number it is.
     */
    public static function internationalNumber(?string $phone): ?string
    {
        $first  = preg_split('~[/,;]~', (string) $phone)[0]; // "0712 345 678 / 0733 ..."
        $digits = preg_replace('/\D/', '', $first);

        return match (true) {
            preg_match('/^0[17]\d{8}$/', $digits) === 1      => '254' . substr($digits, 1),
            preg_match('/^[17]\d{8}$/', $digits) === 1       => '254' . $digits,
            preg_match('/^254[17]\d{8}$/', $digits) === 1    => $digits,
            preg_match('/^00\d{9,15}$/', $digits) === 1      => substr($digits, 2),
            str_starts_with(trim($first), '+') && preg_match('/^\d{9,15}$/', $digits) === 1 => $digits,
            default                                          => null,
        };
    }

    private static function amount(Document $document, float $amount): string
    {
        return $document->organisation->currency . ' ' . number_format($amount, 2);
    }
}
