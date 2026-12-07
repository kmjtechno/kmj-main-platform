<?php

declare(strict_types=1);

// Internal, non-root compiler/probe. The Python finalizer owns publication and sealing.
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Console\ViewCacheCommand;
use Illuminate\Foundation\Exceptions\RegisterErrorViewPaths;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Http\Request;
use Symfony\Component\Finder\Finder;

$phase = 'ARGUMENTS';
try {
    if (! function_exists('posix_geteuid') || posix_geteuid() === 0) {
        throw new RuntimeException('Non-root PHP is required');
    }
    if ($argc !== 4 || ! in_array($argv[1], ['compile', 'probe'], true)) {
        throw new RuntimeException('Unexpected helper arguments');
    }
    [$script, $mode, $application, $argument] = $argv;
    if (realpath($application) !== $application || is_link($application)
        || ! is_readable($application.'/vendor/autoload.php')
        || getenv('VIEW_COMPILED_PATH') !== false) {
        throw new RuntimeException('Application path or inherited cache override');
    }
    if ($mode === 'compile') {
        if (realpath($argument) !== $argument || is_link($argument)
            || ! is_dir($argument) || ! is_writable($argument)
            || count(scandir($argument)) !== 2) {
            throw new RuntimeException('Expected empty private compiler output');
        }
        // This process only: never persist the override into .env or config cache.
        putenv('VIEW_COMPILED_PATH='.$argument);
        $_ENV['VIEW_COMPILED_PATH'] = $argument;
        $_SERVER['VIEW_COMPILED_PATH'] = $argument;
    } elseif (! in_array($argument, ['all', 'health', 'fixture', 'error', 'inertia'], true)) {
        throw new RuntimeException('Unexpected fixed probe');
    }
    umask(0077);
    chdir($application);
    require $application.'/vendor/autoload.php';
    $app = require $application.'/bootstrap/app.php';
    $phase = 'BOOTSTRAP';
    $console = $app->make(ConsoleKernel::class);
    $console->bootstrap();
    $expected = $mode === 'compile' ? $argument : $application.'/storage/framework/views';
    if (! $app->environment('staging') || config('view.compiled') !== $expected
        || ! is_dir($expected) || ($mode === 'probe' && is_writable($expected))) {
        throw new RuntimeException('Final staging cache configuration mismatch');
    }
    $compiler = $app->make('blade.compiler');
    // Match HealthCheck's View::file path exactly: realpath would select another key.
    $health = dirname((new ReflectionClass(HealthCheck::class))->getFileName())
        .'/../resources/health-up.blade.php';

    // Inertia's two locked class components return constant inline Blade.
    // Their raw templates and final-path compiled keys must exist before the
    // web worker enters the root-owned, read-only view directory.
    $inlineClasses = [\Inertia\View\Components\Head::class, \Inertia\View\Components\App::class];

    if ($mode === 'compile') {
        $phase = 'COMPILE_SCOPE';
        $listing = new class extends ViewCacheCommand
        {
            public function sourcePaths(): array
            {
                return $this->paths()
                    ->flatMap(fn ($path) => $this->bladeFilesIn([$path]))
                    ->map(fn ($file) => $file->getRealPath())->unique()->values()->all();
            }
        };
        $listing->setLaravel($app);
        $sources = $listing->sourcePaths();
        $errors = dirname((new ReflectionClass(RegisterErrorViewPaths::class))->getFileName()).'/views';
        foreach ((new Finder)->in($errors)->name('*.blade.php')->files() as $file) {
            $sources[] = $file->getRealPath();
        }
        $sources = array_values(array_unique([...$sources, $health]));
        if (count($sources) < 2 || count($sources) > 1000) {
            throw new RuntimeException('Unexpected compiler source count');
        }
        $phase = 'SOURCE_CLOCK';
        $latest = 0;
        foreach ($sources as $source) {
            if (! is_file($source) || ! is_readable($source)
                || dirname($compiler->getCompiledPath($source)) !== $expected) {
                throw new RuntimeException('Unexpected compiler source');
            }
            $latest = max($latest, filemtime($source));
        }
        if ($latest > time()) {
            throw new RuntimeException('Future source timestamp');
        }
        // Laravel expires equal-second timestamps. Wait once, bounded by monotonic time.
        $deadline = hrtime(true) + 2_000_000_000;
        while (time() <= $latest) {
            if (hrtime(true) >= $deadline) {
                throw new RuntimeException('Source clock did not advance');
            }
            usleep(20_000);
        }
        $phase = 'COMPILE';
        if ($console->call('view:cache') !== 0) {
            throw new RuntimeException('Application view cache failed');
        }
        // Error namespaces are lazy; do not add nonexistent error directories to view:cache.
        foreach ($sources as $source) {
            if ($compiler->isExpired($source)) {
                $compiler->compile($source);
            }
            clearstatcache();
            $compiled = $compiler->getCompiledPath($source);
            if ($compiler->isExpired($source) || ! is_file($compiled)
                || filemtime($compiled) <= filemtime($source)) {
                throw new RuntimeException('Compiled view is not fresh');
            }
        }
        $phase = 'COMPILE_INLINE_COMPONENTS';
        $inline = [];
        foreach ($inlineClasses as $class) {
            // render() is constant for these locked components. Do not invoke
            // their constructors (which can dispatch SSR).
            $raw = (new ReflectionClass($class))->newInstanceWithoutConstructor()->render();
            if (! is_string($raw) || $raw === '' || strlen($raw) > 65536) {
                throw new RuntimeException('Unexpected inline component template');
            }
            $name = hash('xxh128', $raw).'.blade.php';
            $rawPath = $argument.'/'.$name;
            $finalPath = $application.'/storage/framework/views/'.$name;
            $handle = fopen($rawPath, 'x');
            if ($handle === false) {
                throw new RuntimeException('Inline template already exists');
            }
            try {
                if (fwrite($handle, $raw) !== strlen($raw) || ! fflush($handle)) {
                    throw new RuntimeException('Inline template write failed');
                }
            } finally {
                fclose($handle);
            }
            $inline[] = [$rawPath, $finalPath, $raw];
        }
        clearstatcache();
        $inlineLatest = max(array_map(fn ($entry) => filemtime($entry[0]), $inline));
        $deadline = hrtime(true) + 2_000_000_000;
        while (time() <= $inlineLatest) {
            if (hrtime(true) >= $deadline) {
                throw new RuntimeException('Inline source clock did not advance');
            }
            usleep(20_000);
        }
        foreach ($inline as [$rawPath, $finalPath, $raw]) {
            // The compiler is configured to emit into private scratch, but
            // the hash and source comment must name the immutable final path.
            $compiler->setPath($finalPath);
            $compiled = $compiler->compileString($raw);
            $compiled = (new ReflectionMethod($compiler, 'appendFilePath'))->invoke($compiler, $compiled);
            $destination = $compiler->getCompiledPath($finalPath);
            if (dirname($destination) !== $argument || file_exists($destination)) {
                throw new RuntimeException('Inline compiled path collision');
            }
            $handle = fopen($destination, 'x');
            if ($handle === false) {
                throw new RuntimeException('Inline compiled file already exists');
            }
            try {
                if (fwrite($handle, $compiled) !== strlen($compiled) || ! fflush($handle)) {
                    throw new RuntimeException('Inline compiled write failed');
                }
            } finally {
                fclose($handle);
            }
            clearstatcache();
            if (filemtime($destination) <= filemtime($rawPath)) {
                throw new RuntimeException('Inline compiled view is not fresh');
            }
        }
        echo "STAGING_BLADE_COMPILE=PASS\n";
    } else {
        foreach ($argument === 'all' ? ['health', 'fixture', 'error', 'inertia'] : [$argument] as $probe) {
            $phase = 'PROBE_'.strtoupper($probe);
            if ($probe === 'health') {
                $request = Request::create(rtrim((string) config('app.url'), '/').'/up', 'GET',
                    server: ['HTTP_ACCEPT' => 'text/html']);
                $response = $app->make(HttpKernel::class)->handle($request);
                if ($response->getStatusCode() !== 200
                    || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
                    || ! str_contains((string) $response->getContent(), '<html')) {
                    throw new RuntimeException('HTML health render failed');
                }
            } elseif ($probe === 'fixture') {
                $html = $app->make('view')->make('staging-cache-probe', ['probe' => '<final-path>'])->render();
                if (trim($html) !== 'KMJ_STAGING_BLADE_PROBE=&lt;final-path&gt;') {
                    throw new RuntimeException('Ordinary Blade render failed');
                }
            } elseif ($probe === 'inertia') {
                // Exercise actual Component::resolveView and compiled
                // rendering in a fresh process, without dispatching SSR.
                foreach ($inlineClasses as $class) {
                    $component = (new ReflectionClass($class))->newInstanceWithoutConstructor();
                    $raw = $component->render();
                    $path = $expected.'/'.hash('xxh128', $raw).'.blade.php';
                    if (! is_file($path) || file_get_contents($path) !== $raw
                        || $compiler->isExpired($path)) {
                        throw new RuntimeException('Missing or expired immutable inline template');
                    }
                    $name = $component->resolveView();
                    $html = $app->make('view')->make($name, [
                        'response' => null,
                        'slot' => 'KMJ_INLINE_HEAD_PROBE',
                        'pageJson' => '{"component":"KMJInlineProbe"}',
                        'id' => 'kmj-inline-probe',
                    ])->render();
                    $needle = $class === \Inertia\View\Components\Head::class
                        ? 'KMJ_INLINE_HEAD_PROBE' : 'data-page="kmj-inline-probe"';
                    if (! str_contains($html, $needle)) {
                        throw new RuntimeException('Inline component render failed');
                    }
                }
            } else {
                (new RegisterErrorViewPaths)();
                $html = $app->make('view')->make('errors::503', ['exception' => null])->render();
                if (! str_contains($html, '503')) {
                    throw new RuntimeException('Framework error render failed');
                }
            }
            echo 'STAGING_BLADE_'.strtoupper($probe)."=PASS\n";
        }
    }
} catch (Throwable $exception) {
    // Never print response bodies, environment values, application output or exception messages.
    echo 'STAGING_BLADE_CACHE=BLOCKED_'.$phase."\n";
    echo 'FAILURE_CLASS='.$exception::class."\n";
    exit(2);
}
