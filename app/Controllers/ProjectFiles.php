<?php

namespace App\Controllers;

use App\Models\ProjectFileModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Files uploaded to a project (contracts, briefs ...). They are kept outside
 * the web root and only sent after checking that the user may see them.
 */
class ProjectFiles extends BaseController
{
    private const CATEGORIES = 'contract,brief,reference,signed,other';
    private const EXTENSIONS = 'pdf,doc,docx,xls,xlsx,csv,ppt,pptx,txt,png,jpg,jpeg,gif,webp,zip';
    private const MAX_KB     = 20480; // 20 MB

    public function store(int $projectId): ResponseInterface
    {
        $project = $this->findProject($projectId);

        $valid = $this->validate([
            'file' => [
                'label' => 'File',
                'rules' => 'uploaded[file]|max_size[file,' . self::MAX_KB . ']|ext_in[file,' . self::EXTENSIONS . ']',
            ],
            'category' => 'required|in_list[' . self::CATEGORIES . ']',
        ]);

        if (! $valid) {
            return $this->invalidCard($project);
        }

        $file = $this->request->getFile('file');
        $row  = [
            'organisation_id' => $this->org()->id,
            'project_id'      => $project->id,
            'uploaded_by'     => $this->user()->id,
            'category'        => $this->request->getPost('category'),
            'original_name'   => mb_substr($file->getClientName(), -255),
            'mime'            => $file->getMimeType(),
            'size'            => $file->getSize(),
        ];
        // Moves it to writable/uploads/project-files/<id>/<random name>
        $row['path'] = $file->store('project-files/' . $project->id);

        model(ProjectFileModel::class)->insert($row);

        return $this->projectBody($project, 'File uploaded.');
    }

    public function download(int $projectId, int $id): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $file    = $this->findInProject(ProjectFileModel::class, $id, $project);
        $path    = private_path($file->path);

        if (! is_file($path)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->response->download($path, null)->setFileName($file->original_name);
    }

    public function destroy(int $projectId, int $id): ResponseInterface
    {
        $project = $this->findProject($projectId);
        $file    = $this->findInProject(ProjectFileModel::class, $id, $project);

        if (is_file(private_path($file->path))) {
            unlink(private_path($file->path));
        }

        model(ProjectFileModel::class)->delete($file->id);

        return $this->projectBody($project, 'File deleted.');
    }
}
