<?php

namespace Laracord\Console\Commands;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Laracord\Application;
use Phar;
use PhpToken;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process as SymfonyProcess;
use Throwable;

use function Illuminate\Support\artisan_binary;

class BuildCommand extends Command
{
    /**
     * The signature of the command.
     *
     * @var string
     */
    protected $signature = 'bot:build
                            {name=laracord : The name of the build}
                            {--build-version= : The version of the build}';

    /**
     * The description of the command.
     *
     * @var string
     */
    protected $description = 'Build the bot into a single file';

    /**
     * The command aliases.
     *
     * @var array
     */
    protected $aliases = ['app:build'];

    /**
     * The files and directories to include in the build.
     */
    protected array $include = [
        'app',
        'bootstrap',
        'composer.json',
        'composer.lock',
        'config',
        'database',
        'lang',
        'public',
        'resources',
        'routes',
    ];

    /**
     * {@inheritdoc}
     */
    public function isEnabled(): bool
    {
        return $this->laravel instanceof Application && ! $this->laravel->isBuilt();
    }

    /**
     * Execute the console command.
     */
    public function handle(Filesystem $files): int
    {
        if (ini_get('phar.readonly')) {
            return $this->rerun();
        }

        $name = $this->argument('name');
        $version = $this->getBuildVersion();

        $directory = laracord_path('build');
        $build = base_path("builds/{$name}");

        $files->deleteDirectory($directory);
        $files->delete("{$directory}.phar");
        $files->ensureDirectoryExists(dirname($build));

        $this->components->info("Building <fg=blue>{$name}</> {$version}");

        try {
            $this->task('Copying the application', fn () => $this->copyApplication($files, $directory));
            $this->task('Installing the dependencies', fn () => $this->installDependencies($directory, $version));
            $this->task('Compressing the build', fn () => $this->compress($files, $directory, $name));
            $this->task('Testing the build', fn () => $this->testBuild($files, $directory));

            $files->move("{$directory}.phar", $build);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return static::FAILURE;
        } finally {
            $files->deleteDirectory($directory);
            $files->delete("{$directory}.phar");
        }

        $size = Helper::formatMemory($files->size($build));

        $this->components->info("The build is ready at <fg=blue>builds/{$name}</> ({$size}).");

        return static::SUCCESS;
    }

    /**
     * Run a build task.
     */
    protected function task(string $description, Closure $task): void
    {
        $this->components->task($description, function () use ($task) {
            $task();

            return true;
        });
    }

    /**
     * Get the version of the build.
     */
    protected function getBuildVersion(): string
    {
        if ($version = $this->option('build-version')) {
            return $version;
        }

        return trim(Process::path(base_path())->run('git describe --tags --abbrev=0')->output()) ?: '1.0.0';
    }

    /**
     * Copy the application to the build directory.
     */
    protected function copyApplication(Filesystem $files, string $directory): void
    {
        foreach ($this->getIncludedPaths($files) as $path) {
            $sources = $files->isDirectory(base_path($path))
                ? Finder::create()->files()->ignoreDotFiles(false)->in(base_path($path))
                : array_filter([base_path($path)], $files->isFile(...));

            foreach ($sources as $source) {
                $target = $directory.Str::after($source, base_path());

                $files->ensureDirectoryExists(dirname($target));
                $files->copy($source, $target);
            }
        }

        $files->copyDirectory(base_path('vendor'), "{$directory}/vendor");
    }

    /**
     * Get the paths to include in the build.
     */
    protected function getIncludedPaths(Filesystem $files): array
    {
        $autoload = Arr::flatten($files->json(base_path('composer.json'))['autoload'] ?? []);

        return collect([...$this->include, ...$autoload, artisan_binary()])
            ->map(fn (string $path) => rtrim($path, '/'))
            ->filter()
            ->unique()
            ->all();
    }

    /**
     * Install the production dependencies.
     */
    protected function installDependencies(string $directory, string $version): void
    {
        Process::path(base_path())
            ->forever()
            ->env(['COMPOSER_ROOT_VERSION' => ltrim($version, 'v')])
            ->run([
                ...$this->laravel['composer']->findComposer(),
                'install',
                "--working-dir={$directory}",
                '--no-dev',
                '--no-scripts',
                '--no-interaction',
                '--classmap-authoritative',
            ])
            ->throw();
    }

    /**
     * Compress the application into a single file.
     */
    protected function compress(Filesystem $files, string $directory, string $name): void
    {
        foreach ($this->getFiles($directory) as $file) {
            if ($file->getExtension() === 'php' || $file->getRelativePathname() === artisan_binary()) {
                $files->put($file->getPathname(), $this->stripComments($file->getContents()));
            }
        }

        $phar = new Phar("{$directory}.phar");

        $phar->startBuffering();
        $phar->buildFromIterator($this->getFiles($directory)->getIterator(), $directory);
        $phar->compressFiles(Phar::GZ);

        $phar->setStub(str_replace(
            ['{{ name }}', '{{ script }}', '{{ build }}'],
            [$name, artisan_binary(), Str::random()],
            $files->get(__DIR__.'/stubs/build.stub')
        ));

        $phar->stopBuffering();

        $files->chmod("{$directory}.phar", 0755);
    }

    /**
     * Get the files to compress.
     */
    protected function getFiles(string $directory): Finder
    {
        return Finder::create()
            ->files()
            ->in($directory)
            ->ignoreDotFiles(false)
            ->notName(['.DS_Store', '.env*', '.git*'])
            ->notPath([
                '#^bootstrap/cache/#',
                '#^composer\.lock$#',
                '#^database/.+\.sqlite#',
                '#^public/hot$#',
                '#^vendor/[^/]+/[^/]+/(\.github|docs?|examples?|node_modules|tests?|vendor)/#i',
                '#^vendor/(?!.+/licen[cs]e).+\.(md|rst)$#i',
            ]);
    }

    /**
     * Strip the comments while preserving the line numbers.
     */
    protected function stripComments(string $contents): string
    {
        $tokens = PhpToken::tokenize(preg_replace('/^#!.*\R/', '', $contents));

        return implode('', array_map(fn (PhpToken $token) => $token->is([T_COMMENT, T_DOC_COMMENT])
            ? str_repeat("\n", substr_count($token->text, "\n"))
            : $token->text, $tokens));
    }

    /**
     * Ensure the build can be started.
     */
    protected function testBuild(Filesystem $files, string $directory): void
    {
        $files->deleteDirectory($directory);
        $files->ensureDirectoryExists($directory);
        $files->copy("{$directory}.phar", "{$directory}/build");

        Process::path($directory)
            ->forever()
            ->run([PHP_BINARY, 'build', '--version'])
            ->throw();
    }

    /**
     * Run the command with permission to write the build.
     */
    protected function rerun(): int
    {
        $process = new SymfonyProcess([
            PHP_BINARY,
            '-d', 'phar.readonly=0',
            '-d', 'memory_limit=-1',
            ...$_SERVER['argv'],
        ], timeout: null);

        return $process
            ->setTty(SymfonyProcess::isTtySupported())
            ->run(fn (string $type, string $output) => $this->output->write($output));
    }
}
