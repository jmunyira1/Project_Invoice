<?php

namespace App\Libraries;

use App\Entities\Document;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/**
 * A document as a PDF file, in the design (template) it was made with.
 */
class DocumentPdf
{
    public static function render(Document $document): string
    {
        $class = $document->template->getPdfClass();

        if (! class_exists($class)) {
            throw new RuntimeException("PDF template class [{$class}] not found.");
        }

        return (new $class($document, $document->organisation))->generate();
    }

    public static function fileName(Document $document): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $document->number) . '.pdf';
    }

    /**
     * Send it to the browser: to save, or to open in the page.
     */
    public static function respond(ResponseInterface $response, Document $document, bool $download = false): ResponseInterface
    {
        return $response
            ->setContentType('application/pdf', '')
            ->setHeader('Content-Disposition', ($download ? 'attachment' : 'inline') . '; filename="' . self::fileName($document) . '"')
            ->setBody(self::render($document));
    }
}
