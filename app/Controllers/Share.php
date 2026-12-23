<?php

namespace App\Controllers;

use App\Entities\Document;
use App\Libraries\DocumentPdf;
use App\Models\DocumentModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * What clients see when they open the link to a document. There is no login:
 * the long random code in the link is what gives access.
 */
class Share extends BaseController
{
    public function show(string $token): ResponseInterface
    {
        return $this->private()->setBody(view('share/show', ['document' => $this->findDocument($token)]));
    }

    public function pdf(string $token): ResponseInterface
    {
        return DocumentPdf::respond($this->private(), $this->findDocument($token), (bool) $this->request->getGet('download'));
    }

    private function findDocument(string $token): Document
    {
        $document = preg_match('/^[0-9a-f]{32}$/', $token) === 1
            ? model(DocumentModel::class)->where('share_token', $token)->where('sent_at IS NOT NULL')->first()
            : null;

        return $document ?? throw PageNotFoundException::forPageNotFound();
    }

    /**
     * Not for search engines or shared caches, and the link is not passed on
     * to other sites.
     */
    private function private(): ResponseInterface
    {
        return $this->response
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Referrer-Policy', 'no-referrer')
            ->setHeader('Cache-Control', 'private, no-store');
    }
}
