<?php

/*
 * @Author: もりさわかな
 * @LastEditTime: 2026-12-02 11:21:25
 */

namespace Morisawa\Generators\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Morisawa\Generators\FileAlreadyExistsException;
use Morisawa\Generators\JobGenerator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;

class JobCommand extends Command
{
    /**
     * The name of command.
     *
     * @var string
     */
    protected $name = 'mino:job';

    /**
     * The description of command.
     *
     * @var string
     */
    protected $description = 'Create Job.';

    /**
     * The type of class being generated.
     *
     * @var string
     */
    protected $type = 'Job';

    public function __construct()
    {
        parent::__construct();
        $this->ignoreValidationErrors();
    }

    public function handle()
    {
        return $this->laravel->call([$this, 'fire'], func_get_args());
    }

    public function fire()
    {
        $name = Str::studly($this->argument('name'));
        // 判定子路径名称
        $sub = null;
        $_path = $this->option('path');
        $sub = match ($_path) {
            'business', 'b' => 'business',
            'guardian', 'g' => 'guardian',
            'routine', 'r' => 'routine',
            'support', 's' => 'support',
            default => $_path,
        };
        try {
            $generator = new JobGenerator([
                'name' => $name,
                'subpath' => $sub,
            ]);
            $generator->run();

            $this->registerQueue($generator);

            $this->info("Job $name created successfully");
        } catch (FileAlreadyExistsException $e) {
            $this->error('File already exists!');

            return false;
        }
    }

    protected function registerQueue(JobGenerator $generator): void
    {
        $path = $generator->getBasePath().'/Providers/QueueServiceProvider.php';
        $marker = '// :end-queue-routes:';
        $files = $generator->getFilesystem();
        if (! $files->exists($path)) {
            // 与 BindingsCommand 一致，Provider 的模板及启动注册交给 make:provider。
            $this->call('make:provider', ['name' => 'QueueServiceProvider']);
            $provider = $files->get($path);
            $provider = str_replace(
                'use Illuminate\Support\ServiceProvider;',
                'use Illuminate\Support\Facades\Queue;'.PHP_EOL.'use Illuminate\Support\ServiceProvider;',
                $provider,
            );
            $provider = preg_replace(
                '/(public function boot\([^)]*\)(?:\s*:\s*void)?\s*\{)/',
                '$1'.PHP_EOL.'        '.$marker,
                $provider,
                1,
            );
            $files->put($path, $provider);
        }

        $provider = $files->get($path);
        $namespace = substr($generator->getNamespace(), strlen('namespace '), -1);
        $class = '\\'.$namespace.'\\'.$generator->getClass();
        if ($this->hasQueueRoute($provider, $class)) {
            return;
        }
        if (! str_contains($provider, $marker)) {
            $this->warn('Queue route marker '.$marker.' not found in QueueServiceProvider.php.');

            return;
        }

        $segments = explode('\\', $namespace);
        $jobsIndex = array_search('Jobs', $segments, true);
        $queue = $jobsIndex === false ? 'default' : ($segments[$jobsIndex + 1] ?? 'default');
        $route = "Queue::route({$class}::class, '{$queue}');";
        $groupMarker = '// :end-queue-group:'.$queue.':';
        if (str_contains($provider, $groupMarker)) {
            $provider = str_replace($groupMarker, $route.PHP_EOL.'        '.$groupMarker, $provider);
        } else {
            // 兼容已有手写分块，保留分块中已有的队列映射。
            $pattern = '~(/\*\*\s*\*\s*'.preg_quote($queue, '~').'\s*\*/).*?(?=\r?\n[ \t]*/\*\*|\r?\n[ \t]*'.preg_quote($marker, '~').')~s';
            $provider = preg_replace_callback($pattern, static function ($match) use ($route, $groupMarker) {
                return rtrim($match[0]).PHP_EOL.'        '.$route.PHP_EOL.'        '.$groupMarker.PHP_EOL;
            }, $provider, 1, $count);
            if ($count === 0) {
                $group = '/**'.PHP_EOL.'         * '.$queue.PHP_EOL.'         */'.PHP_EOL.
                    '        '.$route.PHP_EOL.'        '.$groupMarker.PHP_EOL.PHP_EOL.'        ';
                $provider = str_replace($marker, $group.$marker, $provider);
            }
        }
        $files->put($path, $provider);
        $this->info("Queue route registered: {$queue}");
    }

    private function hasQueueRoute(string $provider, string $class): bool
    {
        $code = '';
        foreach (token_get_all($provider) as $token) {
            $code .= match (is_array($token) ? $token[0] : null) {
                T_COMMENT, T_DOC_COMMENT => ' ',
                T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE => '""',
                default => is_array($token) ? $token[1] : $token,
            };
        }

        preg_match('~\bnamespace\s+([\w\\\\]+)\s*[;{]~i', $code, $namespace);
        preg_match_all('~^\s*use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?\s*;~im', $code, $uses, PREG_SET_ORDER);
        $imports = [];
        foreach ($uses as $import) {
            $parts = explode('\\', $import[1]);
            $imports[strtolower($import[2] ?? end($parts))] = ltrim($import[1], '\\');
        }

        preg_match_all('~(?<![\w\\\\])(?:Queue|\\\\Illuminate\\\\Support\\\\Facades\\\\Queue)\s*::\s*route\s*\(\s*([\w\\\\]+)\s*::\s*class\s*,~i', $code, $routes);
        foreach ($routes[1] as $reference) {
            if (str_starts_with($reference, '\\')) {
                $resolved = ltrim($reference, '\\');
            } else {
                [$prefix, $suffix] = array_pad(explode('\\', $reference, 2), 2, null);
                $import = $imports[strtolower($prefix)] ?? null;
                $resolved = $import === null
                    ? ltrim(($namespace[1] ?? '').'\\'.$reference, '\\')
                    : $import.($suffix === null ? '' : '\\'.$suffix);
            }

            if (strcasecmp($resolved, ltrim($class, '\\')) === 0) {
                return true;
            }
        }

        return false;
    }

    protected function getArguments()
    {
        return [
            ['name', InputArgument::REQUIRED, 'The name of class being generated.'],
        ];
    }

    protected function getOptions()
    {
        return [
            ['path', 'p', InputOption::VALUE_OPTIONAL, 'Specify subpath (business, guardian, routine, support).'],
        ];
    }
}
