<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

trait BuildsSearchRouteIndex
{
    private const TRANSLATE_PATTERN = '/translate\(\s*([\'"])((?:\\\\.|(?!\1).)*?)\1\s*[,)]/s';

    private const INCLUDE_PATTERN = '/@include(?:If|First|When|Unless)?\(\s*(?:[^\'")]*?,\s*)?[\'"]([^\'"]+)[\'"]/';

    private array $skipped = [];

    protected function skip(string $reason, string $uri): void
    {
        $this->skipped[$reason][] = $uri;
    }

    protected function termMatches(string $uri, array $terms): bool
    {
        foreach ($terms as $term) {
            if (preg_match('~(?<![a-z0-9])' . preg_quote($term, '~') . '(?![a-z0-9])~i', $uri)) {
                return true;
            }
        }

        return false;
    }

    protected function fullPageOnly(string|array|null $bladePath, string $layoutPrefix): string|array|null
    {
        if (is_array($bladePath)) {
            return array_filter($bladePath, fn ($path) => $this->isFullPage($path, $layoutPrefix)) ?: null;
        }

        return $this->isFullPage($bladePath, $layoutPrefix) ? $bladePath : null;
    }

    protected function isFullPage(?string $viewPath, string $layoutPrefix): bool
    {
        if (! $viewPath || ! View::exists($viewPath)) {
            return false;
        }

        $content = File::get(View::getFinder()->find($viewPath));

        return (bool) preg_match('/@extends\(\s*(?:\$\w+\s*\?\?\s*)?[\'"]' . preg_quote($layoutPrefix, '/') . '/', $content)
            || (bool) preg_match('/@extends\(\s*\$\w+\s*\?\?\s*[\'"]layouts\./', $content);
    }

    protected function collectPhrases(?string $viewPath, int $depth = 0, array &$seen = []): array
    {
        if (! $viewPath || isset($seen[$viewPath]) || ! View::exists($viewPath)) {
            return [];
        }

        $seen[$viewPath] = true;
        $content = File::get(View::getFinder()->find($viewPath));
        $phrases = $this->extractTranslateStrings($content);

        if ($depth < 2 && preg_match_all(self::INCLUDE_PATTERN, $content, $includes)) {
            foreach (array_unique($includes[1]) as $partialPath) {
                $phrases = array_merge($phrases, $this->collectPhrases($partialPath, $depth + 1, $seen));
            }
        }

        return array_values(array_unique($phrases));
    }

    protected function getTextDataFromBladeFile($viewPath): ?string
    {
        $text = trim(implode(' ', $this->collectPhrases($viewPath)));

        return $text === '' ? null : $text;
    }

    protected function formatKeywords(string $text): string
    {
        return ucwords(str_replace(['.', '_', '-'], ' ', $text));
    }

    private function extractTranslateStrings(string $content): array
    {
        $phrases = [];

        if (! preg_match_all(self::TRANSLATE_PATTERN, $content, $matches)) {
            return $phrases;
        }

        foreach ($matches[2] as $text) {
            $text = str_replace(["\\'", '\\"'], ["'", '"'], $text);

            if (preg_match('/[{$<]/', $text)) {
                continue;
            }

            $text = preg_replace('/^messages\./', '', $text);
            $text = preg_replace('/[_:\?\.,-]+/', ' ', $text);
            $text = preg_replace('/\d+/', '', $text);
            $text = trim(preg_replace('/\s+/', ' ', $text));

            if ($text !== '') {
                $phrases[] = $text;
            }
        }

        return $phrases;
    }

    private function normalizeText(string $text): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($text)));
    }

    protected function mergeKeywords(string $existing, array $phrases): string
    {
        $blob = $this->normalizeText($existing);
        $added = [];

        foreach ($phrases as $phrase) {
            $normal = $this->normalizeText($phrase);

            if (strlen($normal) < 3 || str_contains($blob, $normal)) {
                continue;
            }

            $added[] = $phrase;
            $blob .= ' ' . $normal;
        }

        if ($added === []) {
            return $existing;
        }

        return trim($existing . ' ' . $this->formatKeywords(implode(' ', $added)));
    }

    protected function routePatterns(iterable $routes): array
    {
        $patterns = [];

        foreach ($routes as $route) {
            try {
                $patterns[] = $route->toSymfonyRoute()->compile()->getRegex();
            } catch (\Throwable) {
                continue;
            }
        }

        return $patterns;
    }

    protected function routeExists(string $uri, array $patterns): bool
    {
        $path = '/' . ltrim($uri, '/');

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    protected function isPharmacyOnly(string ...$haystacks): bool
    {
        return stripos(implode(' ', $haystacks), 'prescription') !== false
            || stripos(implode(' ', $haystacks), 'medicine') !== false;
    }

    protected function syncRoutes(array $existing, array $generated, iterable $routes, bool $prune = false): array
    {
        $patterns = $this->routePatterns(routes: $routes);
        $freshByUri = [];

        foreach ($generated as $row) {
            $freshByUri[$row['URI']][] = $row;
        }

        $stats = ['added' => [], 'pruned' => [], 'stale' => [], 'replaced' => [], 'refreshed' => 0];
        $kept = [];
        $replaced = [];

        foreach ($existing as $row) {
            if ($row['isModified'] ?? false) {
                $kept[] = $row;

                continue;
            }

            if (! $this->routeExists(uri: strtok($row['URI'], '?'), patterns: $patterns)) {
                $this->retire($row, $prune, $stats, $kept);

                continue;
            }

            $fresh = $freshByUri[$row['URI']] ?? [];
            $bladePath = $row['bladePath'] ?? null;

            if (! $this->isFullPage($bladePath, self::LAYOUT) && ! $this->producedBy($fresh, $bladePath)) {
                $pages = array_values(array_filter($fresh, fn ($candidate) => $this->isFullPage($candidate['bladePath'], self::LAYOUT)));

                if ($pages === []) {
                    $this->retire($row, $prune, $stats, $kept);
                } elseif (! isset($replaced[$row['URI']])) {
                    $replaced[$row['URI']] = true;
                    $stats['replaced'][] = $row['URI'];
                    array_push($kept, ...$pages);
                }

                continue;
            }

            $merged = $this->mergeKeywords(existing: $row['keywords'] ?? '', phrases: $this->collectPhrases($bladePath));

            if ($merged !== ($row['keywords'] ?? '')) {
                $row['keywords'] = $merged;
                $stats['refreshed']++;
            }

            $kept[] = $row;
        }

        $known = array_flip(array_column($existing, 'URI'));

        foreach ($generated as $row) {
            if (! isset($known[$row['URI']])) {
                $kept[] = $row;
                $stats['added'][] = $row['URI'];
            }
        }

        return [$kept, $stats];
    }

    private function retire(array $row, bool $prune, array &$stats, array &$kept): void
    {
        if ($prune) {
            $stats['pruned'][] = $row['URI'];

            return;
        }

        $stats['stale'][] = $row['URI'];
        $kept[] = $row;
    }

    private function producedBy(array $fresh, ?string $bladePath): bool
    {
        foreach ($fresh as $candidate) {
            if ($candidate['bladePath'] === $bladePath) {
                return true;
            }
        }

        return false;
    }

    protected function reportSync(array $stats, bool $dryRun): void
    {
        $this->info(sprintf(
            '%sadded %d, refreshed %d, replaced %d, pruned %d, stale %d',
            $dryRun ? '[dry-run] ' : '',
            count($stats['added']),
            $stats['refreshed'],
            count($stats['replaced']),
            count($stats['pruned']),
            count($stats['stale']),
        ));

        foreach (['added', 'replaced', 'pruned', 'stale'] as $group) {
            foreach ($stats[$group] as $uri) {
                $this->line("  {$group}: {$uri}");
            }
        }

        if ($this->output->isVerbose()) {
            foreach ($this->skipped as $reason => $uris) {
                $this->line("  skipped ({$reason}): " . count($uris));

                foreach ($uris as $uri) {
                    $this->line("    {$uri}");
                }
            }
        }
    }

    protected function writeRoutes(string $path, array $rows, array $before, bool $dryRun): void
    {
        if ($dryRun || json_encode($rows) === json_encode($before)) {
            return;
        }

        file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
}
