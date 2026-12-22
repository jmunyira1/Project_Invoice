<?php

namespace Tests\Feature;

use App\Models\OrganisationModel;
use App\Models\ProjectFileModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AppTestCase;

require_once __DIR__ . '/../_support/uploads.php';

/**
 * @internal
 */
final class UploadTest extends AppTestCase
{
    /**
     * @var list<string>
     */
    private array $created = [];

    protected function tearDown(): void
    {
        array_map(static fn (string $file) => is_file($file) && unlink($file), $this->created);
        service('superglobals')->setFilesArray([]);
        parent::tearDown();
    }

    public function testAFileIsKeptPrivatelyAndCanBeDownloadedAndDeleted(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        $response = $this->upload("projects/{$project->id}/files", 'file', 'Contract (final).pdf', "%PDF-1.4\nsigned", ['category' => 'contract'], htmx: true);

        $this->assertSame('success', $this->flashOf($response)['level'], json_encode($this->flashOf($response)));
        $file            = model(ProjectFileModel::class)->where('project_id', $project->id)->first();
        $this->created[] = private_path($file->path);
        $this->assertSame(['Contract (final).pdf', 'contract', 'application/pdf', $owner->id], [$file->original_name, $file->category, $file->mime, $file->uploaded_by]);
        $this->assertStringStartsWith("project-files/{$project->id}/", $file->path);
        $this->assertFileExists(private_path($file->path));
        $this->assertStringStartsNotWith(realpath(FCPATH), realpath(private_path($file->path)), 'Not reachable by URL.');

        /** @var DownloadResponse $download */
        $download = $this->send('GET', "projects/{$project->id}/files/{$file->id}/download")->response();
        $download->buildHeaders();
        $this->assertStringContainsString('attachment; filename="Contract (final).pdf"', $download->getHeaderLine('Content-Disposition'));
        ob_start();
        $download->sendBody();
        $this->assertSame("%PDF-1.4\nsigned", ob_get_clean());

        $this->htmx('DELETE', "projects/{$project->id}/files/{$file->id}")->assertOK();
        $this->assertFileDoesNotExist(private_path($file->path));
        $this->seeNumRecords(0, 'project_files', []);
    }

    public function testScriptsAreNotAccepted(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $this->actingAs($owner);

        foreach (['shell.php' => '<?php echo 1;', 'photo.jpg' => '<?php echo 1;', 'page.html' => '<script></script>'] as $name => $content) {
            $response = $this->upload("projects/{$project->id}/files", 'file', $name, $content, ['category' => 'other'], htmx: true);
            $this->assertSame('danger', $this->flashOf($response)['level'], $name);
        }
        $this->seeNumRecords(0, 'project_files', []);
    }

    public function testTheLogoIsReplacedAndRemoved(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);
        $logo = function () use ($owner): ?string {
            return model(OrganisationModel::class)->find($owner->organisation_id)->logo_path;
        };

        $this->upload('settings/logo', 'logo', 'logo.png', $this->png())->assertSessionHas('success');
        $first           = $logo();
        $this->created[] = upload_path($first);
        $this->assertFileExists(upload_path($first));

        $this->actingAs(model(UserModel::class)->findById($owner->id));
        $this->upload('settings/logo', 'logo', 'logo.png', $this->png())->assertSessionHas('success');
        $second          = $logo();
        $this->created[] = upload_path($second);
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist(upload_path($first), 'The old logo is deleted.');

        $this->actingAs(model(UserModel::class)->findById($owner->id));
        $this->send('DELETE', 'settings/logo')->assertSessionHas('success');
        $this->assertNull($logo());
        $this->assertFileDoesNotExist(upload_path($second));
    }

    public function testALogoMustBeAPicture(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        foreach (['logo.png' => 'not a picture', 'logo.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'] as $name => $content) {
            $this->upload('settings/logo', 'logo', $name, $content)->assertSessionMissing('success');
        }
        $this->assertNull(model(OrganisationModel::class)->find($owner->organisation_id)->logo_path);
    }

    private function upload(string $path, string $field, string $name, string $content, array $data = [], bool $htmx = false): TestResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($tmp, $content);
        $this->created[] = $tmp;
        service('superglobals')->setFilesArray([$field => [
            'name' => $name, 'type' => 'application/octet-stream', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($content),
        ]]);

        return $this->send('POST', $path, $data, $htmx);
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(20, 10));

        return ob_get_clean();
    }
}
