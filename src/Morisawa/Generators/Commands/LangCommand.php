<?php

namespace Morisawa\Generators\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationRuleParser;
use ReflectionClass;
use Stringable;

/**
 * Class LangCommand
 *
 * @author Morisawa Kana
 */
class LangCommand extends Command
{
    /**
     * The name of command.
     *
     * @var string
     */
    protected $name = 'mino:lang';

    /**
     * The description of command.
     *
     * @var string
     */
    protected $description = 'Batch sync all Request rules to the _Validation lang file.';

    /**
     * Execute the command.
     *
     * @return void
     */
    public function handle()
    {
        $this->laravel->call([$this, 'fire'], func_get_args());
    }

    /**
     * Execute the command.
     *
     * @return void
     */
    public function fire()
    {
        $langFile = 'en/_Validation.php';
        $masterFile = lang_path($langFile);
        if (! File::exists($masterFile) || File::size($masterFile) === 0) {
            $this->initializeMasterFile($masterFile);
        }
        try {
            $data = include $masterFile;
            if (! is_array($data)) {
                $data = ['Failed' => 'Operation failed, please try again later.'];
            }
        } catch (\Throwable $e) {
            $data = ['Failed' => 'Operation failed, please try again later.'];
        }
        $requestPath = app_path('Http/Requests');
        if (! File::isDirectory($requestPath)) {
            $this->error("Directory not found: {$requestPath}");

            return;
        }
        $files = File::allFiles($requestPath);
        foreach ($files as $file) {
            $className = $this->getClassFullNameFromFile($file);
            if (! class_exists($className)) {
                continue;
            }
            $reflection = new ReflectionClass($className);
            if ($reflection->isAbstract()) {
                continue;
            }
            $request = new $className;
            if (! isset($request->langPath) || ! method_exists($request, 'rules')) {
                continue;
            }
            $this->syncRequestToData($data, $request);
        }
        $defaultMessages = trans('validation', [], 'en');
        if (is_array($defaultMessages)) {
            $this->fillDefaultMessages($data, $defaultMessages);
        }

        $this->saveDataToMasterFile($masterFile, $data);
        $this->info("Successfully batch synced all rules to: lang/{$langFile}");
    }

    protected function initializeMasterFile($path)
    {
        $dir = dirname($path);
        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        $initial = "<?php\n\nreturn [\n    'Failed' => 'Operation failed, please try again later.',\n];\n";
        File::put($path, $initial);
    }

    protected function syncRequestToData(array &$data, object $request): void
    {
        $parts = explode('.', $request->langPath);
        if ($parts[0] === '_Validation') {
            array_shift($parts);
        }
        $temp = &$data;
        foreach ($parts as $step) {
            if (! isset($temp[$step]) || ! is_array($temp[$step])) {
                $temp[$step] = [];
            }
            $temp = &$temp[$step];
        }
        foreach ($request->rules() as $field => $payload) {
            $individualRules = is_string($payload) ? explode('|', $payload) : Arr::wrap($payload);

            foreach ($individualRules as $rule) {
                if (! is_string($rule) && ! $rule instanceof Stringable) {
                    continue;
                }

                [$ruleName] = ValidationRuleParser::parse((string) $rule);

                if ($ruleName !== '') {
                    $temp[$field.'.'.Str::snake($ruleName)] ??= '';
                }
            }
        }
    }

    private function fillDefaultMessages(array &$data, array $defaultMessages): void
    {
        foreach ($data as $key => &$value) {
            if (is_array($value)) {
                $this->fillDefaultMessages($value, $defaultMessages);
            } elseif ($value === '' && is_string($key) && str_contains($key, '.')) {
                $rule = Str::afterLast($key, '.');
                $message = $defaultMessages[$rule] ?? null;

                if (is_string($message) || (is_array($message) && isset($message['string']))) {
                    $value = $message;
                }
            }
        }
    }

    protected function saveDataToMasterFile(string $path, array $data): void
    {
        File::replace($path, "<?php\n\nreturn ".$this->exportArray($data).";\n");
    }

    private function exportArray(array $data, int $depth = 0): string
    {
        if ($data === []) {
            return '[]';
        }

        $indent = str_repeat('    ', $depth);
        $lines = ['['];

        foreach ($data as $key => $value) {
            $exportedValue = is_array($value) ? $this->exportArray($value, $depth + 1) : var_export($value, true);
            $lines[] = $indent.'    '.var_export($key, true).' => '.$exportedValue.',';
        }

        $lines[] = $indent.']';

        return implode("\n", $lines);
    }

    protected function getClassFullNameFromFile($file)
    {
        $relativePath = $file->getRelativePathname();

        return 'App\\Http\\Requests\\'.str_replace(['/', '.php'], ['\\', ''], $relativePath);
    }

    public function getArguments()
    {
        return [];
    }
}
