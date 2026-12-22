<?php
/**
 * seo301redirect
 *
 * 存在しない URL を開いたときに、新しいリソースへ転送する
 *
 * @category    plugin
 * @version     0.1.0
 * @license     http://www.gnu.org/copyleft/gpl.html GNU Public License (GPL)
 * @author      yama (https://kyms.jp)
 * @internal    @events        OnPageNotFound
 * @internal    @modx_category Navigation
 * @internal    @properties &redirects=転送表（1 行に「古い URL」と「転送先のリソース ID か URL」を空白で区切って書く）;textarea; &guess_id=ID の URL（23.html）を推測して転送;list;yes,no;yes
 */

if (event()->name !== 'OnPageNotFound') {
    return;
}

/*
 * URL を比べられる形にする: サイトの基準の URL（MODX_BASE_URL）からのパス（デコード済み）と、クエリ文字列。
 * ドメインは見ない（古いドメインの URL を転送表に書いても、パスで合う）
 */
$normalize = static function ($url) {
    $path = rawurldecode((string) parse_url((string) $url, PHP_URL_PATH));
    if (strpos($path, MODX_BASE_URL) === 0) {
        $path = substr($path, strlen(MODX_BASE_URL));
    }
    $query = (string) parse_url((string) $url, PHP_URL_QUERY);

    return ltrim($path, '/') . ($query !== '' ? '?' . $query : '');
};

$current = $normalize(request_uri());

/*
 * 転送する（sendRedirect() は exit する）。
 * 転送先（リソース ID か URL）が今の URL と同じなら、転送せずに false を返す（同じ URL への転送を繰り返さないように）
 */
$redirect = static function ($target, $responseCode) use ($normalize, $current) {
    $url = preg_match('/^[1-9][0-9]*$/', (string) $target)
        ? evo()->makeUrl((int) $target, '', '', 'full')
        : (string) $target;
    if ($url === '' || $normalize($url) === $current) {
        return false;
    }
    evo()->sendRedirect($url, 0, 'REDIRECT_HEADER', $responseCode);
    return true;
};

// 転送表に書いた URL は 301（恒久的な転送）
foreach (preg_split('/\R/', (string) event()->param('redirects', '')) as $line) {
    $line = trim($line);
    if ($line === '' || strpos($line, '#') === 0) {
        continue;
    }
    $pair = preg_split('/\s+/', $line, 2);
    if (count($pair) < 2 || $normalize($pair[0]) !== $current) {
        continue;
    }
    if (!$redirect(trim($pair[1]), 'HTTP/1.1 301 Moved Permanently')) {
        evo()->logEvent(
            0,
            2,
            '転送表の行の転送先が、開いた URL と同じなので転送しませんでした: ' . $line,
            'seo301redirect'
        );
    }
    return;
}

// ID の URL（23.html・23/）は、その ID のリソースへ 302（推測なので、ブラウザに覚えさせない）
if (event()->param('guess_id', 'yes') !== 'yes') {
    return;
}
$path = explode('?', $current, 2)[0];
$suffix = (string) evo()->config('friendly_url_suffix');
$pattern = '@(?:^|/)([1-9][0-9]*)(?:' . ($suffix !== '' ? preg_quote($suffix, '@') . '|' : '') . '/)?$@';
if (!preg_match($pattern, $path, $matches) || !evo()->getDocument((int) $matches[1], 'id')) {
    return;
}
$redirect($matches[1], 'HTTP/1.1 302 Found');
