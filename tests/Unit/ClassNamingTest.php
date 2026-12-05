<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Owner rule: no "--" and no "_" in any CSS class name, in the SCSS or in
 * the markup that uses it.
 */
class ClassNamingTest extends TestCase
{
    public function test_scss_selectors_use_no_double_hyphen_or_underscore(): void
    {
        $checked = 0;

        foreach ($this->files('resources/scss', 'scss') as $path) {
            $css = preg_replace(['#//[^\n]*#', '#/\*.*?\*/#s'], '', file_get_contents($path));
            preg_match_all('/(?<![\w-])\.(-?[a-zA-Z][\w-]*)/', preg_replace('/url\([^)]*\)|\d+\.\d+/', '', $css), $matches);

            foreach ($matches[1] as $class) {
                $this->assertDoesNotMatchRegularExpression('/--|_/', $class, "{$path}: .{$class}");
                $checked++;
            }
        }

        $this->assertGreaterThan(200, $checked, 'Expected to find the stylesheet selectors.');
    }

    public function test_markup_class_attributes_use_no_double_hyphen_or_underscore(): void
    {
        foreach ($this->files('resources/views', 'php') as $path) {
            if (str_contains($path, '/mail/') || str_contains($path, '/components/mail/')) {
                continue;
            }

            preg_match_all('/\bclass="([^"]*)"/', file_get_contents($path), $matches);

            foreach ($matches[1] as $attribute) {
                foreach (preg_split('/\s+/', preg_replace('/\{\{.*?\}\}|@\w+\(.*?\)/', '', $attribute)) as $class) {
                    $this->assertDoesNotMatchRegularExpression('/--|_/', $class, "{$path}: {$class}");
                }
            }
        }
    }

    private function files(string $directory, string $extension): array
    {
        $root = dirname(__DIR__, 2).'/'.$directory;
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() === $extension || str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
