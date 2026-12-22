<?php

namespace App\Controllers;

use App\Models\OrganisationModel;
use App\Models\TemplateModel;
use App\Pdf\SampleDataFactory;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Templates extends BaseController
{
    public function index(): string
    {
        return view('templates/index', [
            'templates' => model(TemplateModel::class)->orderBy('id')->findAll(),
            'defaultId' => $this->org()->default_template_id,
        ]);
    }

    public function setDefault(int $id): ResponseInterface
    {
        $template = model(TemplateModel::class)->find($id) ?? throw PageNotFoundException::forPageNotFound();

        model(OrganisationModel::class)->update($this->org()->id, ['default_template_id' => $template->id]);

        return $this->goBack("\"{$template->name}\" is now your default template.");
    }

    /**
     * A sample PDF in this template, with made-up data (nothing is saved).
     */
    public function preview(int $id): ResponseInterface
    {
        $template = model(TemplateModel::class)->find($id);
        $class    = $template?->getPdfClass();

        if ($class === null || ! class_exists($class)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $pdf = new $class(SampleDataFactory::document($template), SampleDataFactory::organisation($this->org()));

        return $this->response
            ->setContentType('application/pdf', '')
            ->setHeader('Content-Disposition', 'inline; filename="preview-' . $template->slug . '.pdf"')
            ->setBody($pdf->generate());
    }
}
