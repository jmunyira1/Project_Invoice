<?php

namespace App\Pdf;

use App\Entities\Client;
use App\Entities\Document;
use App\Entities\DocumentLine;
use App\Entities\Organisation;
use App\Entities\Project;
use App\Entities\Template;
use CodeIgniter\I18n\Time;

/**
 * Made-up data for template previews. Nothing here is saved.
 */
class SampleDataFactory
{
    /**
     * The real organisation, with the gaps in its details filled in.
     */
    public static function organisation(Organisation $real): Organisation
    {
        return new Organisation([
            'id'               => $real->id,
            'name'             => $real->name,
            'email'            => $real->email,
            'phone'            => $real->phone ?? '+254 700 000 000',
            'address'          => $real->address ?? "123 Business Park\nNairobi, Kenya",
            'currency'         => $real->currency,
            'logo_path'        => $real->logo_path,
            'kra_pin'          => $real->kra_pin ?? 'P051234567X',
            'vat_registered'   => $real->vat_registered,
            'default_tax_rate' => $real->default_tax_rate,
        ]);
    }

    /**
     * A sample invoice with five lines.
     */
    public static function document(Template $template): Document
    {
        $client = new Client([
            'name'    => 'Acme Corporation',
            'email'   => 'billing@acme.com',
            'phone'   => '+254 722 123 456',
            'address' => "456 Client Avenue\nMombasa, Kenya",
            'kra_pin' => 'P052416465L',
        ]);

        $project = new Project(['id' => 0, 'title' => 'Sample Project']);
        $project->setRelation('client', $client);

        $document = new Document([
            'id'         => 0,
            'number'     => 'INV-' . date('ym') . '-001',
            'type'       => 'invoice',
            'issue_date' => Time::today()->toDateString(),
            'due_date'   => Time::today()->addDays(30)->toDateString(),
            'notes'      => 'Thank you for your business. Payment is due within 30 days.',
        ]);

        return $document
            ->setRelation('client', $client)
            ->setRelation('project', $project)
            ->setRelation('template', $template)
            ->setRelation('allocations', [])
            ->setRelation('lines', [
                self::line('Brand Identity Design', 'Logo, colour palette and brand guidelines', 1, 45000),
                self::line('Website Design', 'UI/UX design for 5 pages', 1, 60000),
                self::line('Website Development', 'Frontend and backend development', 1, 80000),
                self::line('Content Writing', 'Copywriting for all pages', 3, 8000),
                self::line('Monthly Maintenance', 'Hosting and support retainer', 12, 5000),
            ]);
    }

    private static function line(string $name, string $description, float $quantity, float $price, float $taxRate = 16): DocumentLine
    {
        return new DocumentLine([
            'name'        => $name,
            'description' => $description,
            'quantity'    => $quantity,
            'unit_price'  => $price,
            'total_price' => $quantity * $price,
            'tax_rate'    => $taxRate,
            'sort_order'  => 0,
        ]);
    }
}
