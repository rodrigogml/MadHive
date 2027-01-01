<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Entity\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;

trait UsesLocalGit
{
    protected const API = '/api/projects/leitura/git/';

    protected FilesystemAdapter $disk;

    protected string $directory;

    private string $gitFolder;

    protected function tearDown(): void
    {
        try {
            if (isset($this->disk)) {
                $root = realpath($this->disk->path(''));
                $parent = realpath(storage_path('framework/testing/disks'));
                if ($root && $parent && dirname($root) === $parent && str_starts_with(basename($root), 'project-git-'.getmypid().'-')) {
                    // Os objetos gravados pelo Git no Windows são somente leitura.
                    if (PHP_OS_FAMILY === 'Windows') {
                        foreach (Finder::create()->in($root)->files()->ignoreVCS(false)->ignoreDotFiles(false) as $file) {
                            if (! $file->isLink()) {
                                chmod($file->getPathname(), 0600);
                            }
                        }
                    }
                    File::deleteDirectory($root);
                    self::assertDirectoryDoesNotExist($root);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    protected function gitProject(string $folder = ''): void
    {
        $this->actingAs(User::create(['name' => 'Teste', 'email' => 'git@example.test', 'password' => Str::random()]));
        $this->gitFolder = $folder;
        $this->disk = Storage::fake('project-git-'.getmypid().'-'.Str::random(6));
        $this->disk->makeDirectory('projeto/'.$folder);
        $this->directory = realpath($this->disk->path('projeto/'.$folder));
        $project = new Project;
        $project->id = 'leitura';
        $project->name = 'Produto';
        $project->assignDirectory(realpath($this->disk->path('projeto')));
        $project->save();
    }

    /** Cria apenas fixtures no volume de teste sem usar credenciais, assinatura ou hooks do desenvolvedor. */
    protected function git(string ...$args): string
    {
        $process = new Process(['git', '-c', 'user.email=teste@example.test', '-c', 'user.name=Ana',
            '-c', 'core.autocrlf=false', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgSign=false', ...$args],
            $this->directory, [
                'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null',
                'GIT_DIR' => false, 'GIT_WORK_TREE' => false, 'GIT_INDEX_FILE' => false,
            ]);

        return trim($process->mustRun()->getOutput());
    }

    protected function gitVersion(): string
    {
        return $this->postJson(self::API.'status', ['root' => $this->gitFolder])->assertOk()->json('version');
    }

    protected function gitPost(string $action, array $data = []): TestResponse
    {
        return $this->postJson(self::API.'local/'.$action, $data + [
            'root' => $this->gitFolder,
            'version' => $data['version'] ?? ($action === 'init' ? '' : $this->gitVersion()),
        ]);
    }
}
