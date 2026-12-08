<?php

declare(strict_types=1);

const SITE_ORIGIN = 'https://souljourneywithcarrie.com';

/** Discover public pages served as directory indexes. */
function discoverPages(string $directory, string $path = '/'): array
{
    $urls = [];
    $index = $directory . '/index.html';
    if (is_file($index)) {
        $html = file_get_contents($index);
        if ($html !== false && preg_match('~<head\b[^>]*>(.*?)</head>~is', $html, $matches)) {
            $head = $matches[1];
            $url = SITE_ORIGIN . $path;
            $noindex = preg_match('~<meta\b(?=[^>]*\bname\s*=\s*["\x27](?:robots|googlebot)["\x27])(?=[^>]*\bcontent\s*=\s*["\x27][^"\x27>]*\b(?:noindex|none)\b)[^>]*>~i', $head);
            $hasCanonical = preg_match('~<link\b(?=[^>]*\brel\s*=\s*["\x27]canonical["\x27])[^>]*\bhref\s*=\s*["\x27]([^"\x27]+)["\x27][^>]*>~i', $head, $canonical);
            if (!$noindex && (!$hasCanonical || $canonical[1] === $url || $canonical[1] === $path)) {
                $urls[] = $url;
            }
        }
    }

    foreach (glob($directory . '/*', GLOB_ONLYDIR) ?: [] as $child) {
        $slug = basename($child);
        if (in_array($slug, ['assets', 'node_modules', 'vendor'], true) ||
            is_link($child) || !preg_match('~^[a-z0-9]+(?:-[a-z0-9]+)*$~D', $slug)) {
            continue;
        }
        foreach (discoverPages($child, $path . $slug . '/') as $url) {
            $urls[] = $url;
        }
    }

    return $urls;
}

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: no-cache');

$urls = discoverPages(__DIR__);
sort($urls, SORT_STRING);

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($urls as $url) {
    echo '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc></url>\n";
}
echo "</urlset>\n";
