<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Installer\WindowsCodexPackage;
use App\Codex\Service\CodexInstaller;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

final class CodexInstallerTest extends TestCase
{
    private string $local;

    private string $versions;

    private WindowsCodexPackage&MockObject $package;

    private CodexInstaller $installer;

    protected function setUp(): void
    {
        $this->local = realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'MadHive installer '.bin2hex(random_bytes(8));
        mkdir($this->local, 0700);
        $this->versions = $this->local.'/MadHive/codex/versions';
        $this->package = $this->createMock(WindowsCodexPackage::class);
        $this->installer = new CodexInstaller($this->package, $this->local);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->local);
    }

    public function test_latest_reads_the_official_tag_without_installing(): void
    {
        $this->package->expects(self::once())->method('npm')
            ->with(['view', '@openai/codex@latest', 'version', '--json'], self::callback(is_dir(...)))
            ->willReturn('"0.180.0"');
        self::assertSame('0.180.0', $this->installer->latest());
        self::assertSame(['.', '..'], scandir($this->versions));
    }

    public function test_updates_preserve_the_installation_path_and_replace_the_entire_package(): void
    {
        self::assertSame([], $this->installer->installations());
        self::assertDirectoryDoesNotExist($this->versions);
        $this->package->expects(self::exactly(3))->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work, version: substr($arguments[1], strlen('@openai/codex@')));

                return '';
            }
        );
        $this->package->method('verify')->willReturnCallback(static function (string $binary, string $version): void {
            self::assertSame($version, file_get_contents($binary));
        });
        $binary = $this->installer->install('1.2.3');
        self::assertSame([['id' => '1.2.3', 'version' => '1.2.3']], $this->installer->installations());
        file_put_contents($this->versions.'/1.2.3/old', 'recurso removido');
        $current = '1.2.3';
        foreach (['1.2.4', '1.2.10'] as $next) {
            self::assertSame($binary, $this->installer->upgrade('1.2.3', $current, $next));
            self::assertSame($binary, $this->installer->managed('1.2.3'));
            self::assertSame($next, file_get_contents($binary));
            self::assertSame($next, file_get_contents($this->versions.'/1.2.3/codex-path/rg.exe'));
            self::assertFileDoesNotExist($this->versions.'/1.2.3/old');
            self::assertSame(['.', '..', '1.2.3'], scandir($this->versions));
            self::assertSame([['id' => '1.2.3', 'version' => $next]], $this->installer->installations());
            $current = $next;
        }

        $this->expectException(RuntimeException::class);
        $this->installer->install('1.2.3');
    }

    public function test_progress_tracks_the_real_steps_and_skips_download_when_reusing_a_copy(): void
    {
        $events = [];
        $progress = static function (string $phase) use (&$events): void {
            $events[] = $phase;
        };
        $this->package->expects(self::exactly(2))->method('npm')->willReturnCallback(
            function (array $arguments, string $work) use (&$events): string {
                $events[] = 'npm';
                $this->stage($work, version: substr($arguments[1], strlen('@openai/codex@')));

                return '';
            }
        );
        $this->package->method('verify')->willReturnCallback(static function () use (&$events): void {
            $events[] = 'signature';
        });

        $binary = $this->installer->install('1.2.3', $progress);
        self::assertSame(['download', 'npm', 'verify', 'signature', 'install'], $events);

        $events = [];
        self::assertSame($binary, $this->installer->install('1.2.3', $progress));
        self::assertSame(['verify', 'signature'], $events);

        $events = [];
        self::assertSame($binary, $this->installer->upgrade('1.2.3', '1.2.3', '1.3.0', $progress));
        self::assertSame(['signature', 'download', 'npm', 'verify', 'signature', 'install', 'signature'], $events);
    }

    public function test_removal_only_deletes_the_confirmed_copy_and_its_nested_resources(): void
    {
        $this->existingPackage();
        $this->stage($this->local, version: '1.2.5');
        rename($this->local.'/node_modules/@openai/codex-win32-x64/vendor/x86_64-pc-windows-msvc', $this->versions.'/1.2.5');
        mkdir($this->versions.'/1.2.3/bin/tmp/arg0', 0700, true);
        file_put_contents($this->versions.'/1.2.3/bin/tmp/arg0/.lock', '');
        $this->package->expects(self::never())->method('npm');
        $this->package->expects(self::never())->method('verify');

        $this->installer->remove('1.2.3', '1.2.3');

        self::assertDirectoryDoesNotExist($this->versions.'/1.2.3');
        self::assertSame([['id' => '1.2.5', 'version' => '1.2.5']], $this->installer->installations());
        self::assertSame('1.2.5', file_get_contents($this->versions.'/1.2.5/bin/codex.exe'));
    }

    public function test_removal_of_an_upgraded_copy_requires_the_original_id_and_current_version(): void
    {
        $this->existingPackage();
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work, version: '1.2.5');

                return '';
            }
        );
        $this->installer->upgrade('1.2.3', '1.2.3', '1.2.5');
        try {
            $this->installer->remove('1.2.3', '1.2.3');
            self::fail('A confirmação da versão anterior não deve apagar a atualização.');
        } catch (RuntimeException) {
            self::assertSame([['id' => '1.2.3', 'version' => '1.2.5']], $this->installer->installations());
        }
        $this->installer->remove('1.2.3', '1.2.5');
        self::assertSame(['.', '..'], scandir($this->versions));
    }

    #[DataProvider('invalidVersions')]
    public function test_removal_rejects_paths_and_non_version_ids(string $id): void
    {
        $this->existingPackage();
        $this->package->expects(self::never())->method('verify');
        try {
            $this->installer->remove($id, '1.2.3');
            self::fail('Identificador inválido.');
        } catch (RuntimeException) {
            self::assertSame([['id' => '1.2.3', 'version' => '1.2.3']], $this->installer->installations());
        }
    }

    public function test_removal_rejects_directories_without_a_valid_package(): void
    {
        $this->existingPackage();
        $this->package->expects(self::never())->method('verify');
        unlink($this->versions.'/1.2.3/codex-package.json');
        try {
            $this->installer->remove('1.2.3', '1.2.3');
            self::fail('A pasta sem manifesto deve ser preservada.');
        } catch (RuntimeException) {
            self::assertFileExists($this->versions.'/1.2.3/bin/codex.exe');
        }
    }

    public function test_removal_rejects_a_nested_junction_before_touching_any_file(): void
    {
        $this->existingPackage();
        $this->package->expects(self::never())->method('verify');
        $other = $this->local.DIRECTORY_SEPARATOR.'outra pasta';
        mkdir($other);
        file_put_contents($other.'/manter', 'outros dados');
        $link = realpath($this->versions.'/1.2.3/codex-resources').DIRECTORY_SEPARATOR.'externo';
        if (PHP_OS_FAMILY === 'Windows') {
            (new Process([
                'powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
                'New-Item -ItemType Junction -Path $env:TEST_LINK -Target $env:TEST_OTHER -ErrorAction Stop | Out-Null',
            ], env: ['TEST_LINK' => $link, 'TEST_OTHER' => $other]))->mustRun();
        } else {
            symlink($other, $link);
        }
        try {
            $this->installer->remove('1.2.3', '1.2.3');
            self::fail('Uma junção em recursos adicionais deve impedir toda a exclusão.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('link', $error->getMessage());
            self::assertSame('outros dados', file_get_contents($other.'/manter'));
            self::assertSame([['id' => '1.2.3', 'version' => '1.2.3']], $this->installer->installations());
        } finally {
            if (PHP_OS_FAMILY === 'Windows') {
                rmdir($link);
            } else {
                unlink($link);
            }
        }
    }

    public static function invalidUpdates(): iterable
    {
        yield 'chave inválida' => ['../1.2.3', '1.2.3', '1.2.4'];
        yield 'ausente' => ['1.2.1', '1.2.1', '1.2.4'];
        yield 'versão mudou' => ['1.2.3', '1.2.2', '1.2.4'];
        yield 'versão atual malformada' => ['1.2.3', '', '1.2.4'];
        yield 'destino malformado' => ['1.2.3', '1.2.3', '1.2.4 --global'];
        yield 'mesma versão' => ['1.2.3', '1.2.3', '1.2.3'];
        yield 'retrocesso' => ['1.2.3', '1.2.3', '1.2.2'];
    }

    #[DataProvider('invalidUpdates')]
    public function test_invalid_or_stale_updates_never_download(string $installation, string $current, string $next): void
    {
        $this->existingPackage();
        $this->package->expects(self::never())->method('npm');
        $this->expectException(RuntimeException::class);
        $this->installer->upgrade($installation, $current, $next);
    }

    public static function verificationFailures(): iterable
    {
        yield 'assinatura da versão baixada' => [false];
        yield 'verificação após troca' => [true];
    }

    #[DataProvider('verificationFailures')]
    public function test_validation_failure_preserves_the_original_installation(bool $afterSwap): void
    {
        $this->existingPackage();
        $binary = realpath($this->versions.'/1.2.3/bin/codex.exe');
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work, version: '1.3.0');

                return '';
            }
        );
        $this->package->method('verify')->willReturnCallback(
            static function (string $path, string $version) use ($binary, $afterSwap): void {
                if ($version === '1.3.0' && ($binary === $path) === $afterSwap) {
                    self::assertSame('1.3.0', file_get_contents($path));
                    throw new RuntimeException('pacote recusado');
                }
            }
        );

        try {
            $this->installer->upgrade('1.2.3', '1.2.3', '1.3.0');
            self::fail('A atualização deveria ter sido interrompida.');
        } catch (RuntimeException $error) {
            self::assertSame('pacote recusado', $error->getMessage());
        }
        self::assertSame($binary, $this->installer->managed('1.2.3'));
        self::assertSame('1.2.3', file_get_contents($binary));
        self::assertSame(['.', '..', '1.2.3'], scandir($this->versions));
        self::assertSame([['id' => '1.2.3', 'version' => '1.2.3']], $this->installer->installations());
    }

    public function test_listing_skips_incomplete_packages_and_mismatched_markers_without_executing_them(): void
    {
        $this->existingPackage();
        $this->package->expects(self::never())->method('verify');
        mkdir($this->versions.'/1.0.0');
        mkdir($this->versions.'/.npm-pendente');
        self::assertSame([['id' => '1.2.3', 'version' => '1.2.3']], $this->installer->installations());
        foreach (['1.2.2', '1.2.4', '../1.2.3'] as $version) {
            file_put_contents($this->versions.'/1.2.3/.madhive-version', $version);
            self::assertSame([], $this->installer->installations());
            self::assertNull($this->installer->managed('1.2.3'));
        }
    }

    public function test_upgrade_does_not_overwrite_an_installation_changed_during_download(): void
    {
        $this->existingPackage();
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work, version: '1.3.0');
                rename($this->versions.'/1.2.3', $this->local.'/anterior');
                mkdir($this->versions.'/1.2.3');
                file_put_contents($this->versions.'/1.2.3/other', 'alteração concorrente');

                return '';
            }
        );

        try {
            $this->installer->upgrade('1.2.3', '1.2.3', '1.3.0');
            self::fail('A instalação mudou após a confirmação.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('mudou', $error->getMessage());
        }
        self::assertSame('alteração concorrente', file_get_contents($this->versions.'/1.2.3/other'));
        self::assertSame(['.', '..', '1.2.3'], scandir($this->versions));
    }

    public static function invalidVersions(): iterable
    {
        yield 'vazia' => [''];
        yield 'pré-lançamento' => ['1.0.0-beta.1'];
        yield 'canal' => ['latest'];
        yield 'zero à esquerda' => ['01.0.0'];
        yield 'argumento adicional' => ['1.0.0 --global'];
        yield 'diretório relativo' => ['../1.0.0'];
        yield 'diretório do Windows' => ['1.0.0\..\outra'];
        yield 'linha extra' => ["1.0.0\n"];
        yield 'nulo embutido' => ["1.0.0\0"];
    }

    #[DataProvider('invalidVersions')]
    public function test_version_cannot_select_a_path_or_pass_options_to_npm(string $version): void
    {
        $this->package->expects(self::never())->method('npm');
        self::assertNull($this->installer->managed($version));
        $this->expectException(RuntimeException::class);
        $this->installer->install($version);
    }

    public function test_malformed_npm_response_is_not_a_version(): void
    {
        $this->package->expects(self::once())->method('npm')->willReturn('{"version":"0.180.0"}');
        $this->expectException(RuntimeException::class);
        $this->installer->latest();
    }

    public static function architectures(): iterable
    {
        yield 'x64' => ['x64', 'x86_64'];
        yield 'arm64' => ['arm64', 'aarch64'];
    }

    #[DataProvider('architectures')]
    public function test_reuses_only_a_verified_complete_native_package(string $cpu, string $architecture): void
    {
        self::assertNull($this->installer->managed('1.2.3'));
        self::assertDirectoryDoesNotExist($this->versions);
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work) use ($cpu, $architecture): string {
                self::assertSame('install', $arguments[0]);
                self::assertSame('@openai/codex@1.2.3', $arguments[1]);
                self::assertContains('--no-bin-links', $arguments);
                $this->stage($work, $cpu, $architecture);

                return '';
            }
        );
        $this->package->expects(self::exactly(3))->method('verify')->with(self::callback(is_file(...)), '1.2.3', self::callback(is_dir(...)));
        $binary = $this->installer->install('1.2.3');
        self::assertSame(realpath($this->versions.'/1.2.3/bin/codex.exe'), $binary);
        self::assertSame($binary, $this->installer->managed('1.2.3'));
        self::assertSame($binary, $this->installer->install('1.2.3'));
        self::assertSame(['.', '..', '1.2.3'], scandir($this->versions));

        unlink($this->versions.'/1.2.3/codex-path/rg.exe');
        self::assertNull($this->installer->managed('1.2.3'));
        $this->expectException(RuntimeException::class);
        $this->installer->install('1.2.3');
    }

    public function test_failed_signature_leaves_the_prior_release_untouched_and_removes_staging(): void
    {
        mkdir($this->versions.'/1.2.2', 0700, true);
        file_put_contents($this->versions.'/1.2.2/previous', 'anterior');
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work);

                return '';
            }
        );
        $this->package->expects(self::once())->method('verify')->willThrowException(new RuntimeException('assinatura inválida'));
        $events = [];
        try {
            $this->installer->install('1.2.3', static function (string $phase) use (&$events): void {
                $events[] = $phase;
            });
            self::fail('A publicação deveria ter sido interrompida.');
        } catch (RuntimeException $error) {
            self::assertSame('assinatura inválida', $error->getMessage());
        }
        self::assertSame(['download', 'verify'], $events);
        self::assertSame(['.', '..', '1.2.2'], scandir($this->versions));
        self::assertSame('anterior', file_get_contents($this->versions.'/1.2.2/previous'));
    }

    public function test_binary_with_a_different_manifest_version_is_not_executed(): void
    {
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work);

                return '';
            }
        );
        $this->package->expects(self::never())->method('verify');
        $this->expectException(RuntimeException::class);
        $this->installer->install('1.2.4');
    }

    public function test_managed_rejects_an_unsigned_binary_even_if_the_manifest_is_valid(): void
    {
        $this->existingPackage();
        $this->package->expects(self::once())->method('verify');
        self::assertNotNull($this->installer->managed('1.2.3'));

        $installer = new CodexInstaller(localAppData: $this->local);
        self::assertNull($installer->managed('1.2.3'));
    }

    public function test_publication_preserves_a_competing_installation(): void
    {
        $this->package->expects(self::once())->method('npm')->willReturnCallback(
            function (array $arguments, string $work): string {
                $this->stage($work);

                return '';
            }
        );
        $this->package->expects(self::once())->method('verify')->willReturnCallback(function (): void {
            mkdir($this->versions.'/1.2.3');
            file_put_contents($this->versions.'/1.2.3/other', 'outra instalação');
        });

        try {
            $this->installer->install('1.2.3');
            self::fail('O diretório de destino já estava ocupado.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('publicar', $error->getMessage());
        }
        self::assertSame('outra instalação', file_get_contents($this->versions.'/1.2.3/other'));
        self::assertSame(['.', '..', '1.2.3'], scandir($this->versions));
    }

    public function test_unavailable_local_directory_does_not_fall_back_to_user_installation(): void
    {
        $installer = new CodexInstaller($this->package, $this->local.'/missing');
        $this->package->expects(self::never())->method('npm');
        self::assertNull($installer->managed('1.2.3'));
        $this->expectException(RuntimeException::class);
        $installer->install('1.2.3');
    }

    private function existingPackage(): void
    {
        $this->stage($this->local);
        mkdir($this->versions, 0700, true);
        rename($this->local.'/node_modules/@openai/codex-win32-x64/vendor/x86_64-pc-windows-msvc', $this->versions.'/1.2.3');
    }

    private function stage(string $work, string $cpu = 'x64', string $architecture = 'x86_64', string $version = '1.2.3'): void
    {
        $target = $architecture.'-pc-windows-msvc';
        $directory = $work."/node_modules/@openai/codex-win32-$cpu/vendor/$target";
        foreach (['bin', 'codex-resources', 'codex-path'] as $folder) {
            mkdir($directory.'/'.$folder, 0700, true);
        }
        foreach (['bin/codex.exe', 'bin/codex-code-mode-host.exe', 'codex-path/rg.exe',
            'codex-resources/codex-command-runner.exe', 'codex-resources/codex-windows-sandbox-setup.exe'] as $file) {
            file_put_contents($directory.'/'.$file, $version);
        }
        file_put_contents($directory.'/codex-package.json', json_encode([
            'version' => $version, 'variant' => 'codex', 'target' => $target, 'entrypoint' => 'bin/codex.exe',
        ], JSON_THROW_ON_ERROR));
    }
}
