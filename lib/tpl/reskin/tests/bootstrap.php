<?php

/** Temporary DokuWiki environment for the tests; the site's own configuration is never loaded. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$sandbox = sys_get_temp_dir() . '/reskin-tests-' . bin2hex(random_bytes(8));
mkdir($sandbox, 0700);
register_shutdown_function(static function () use ($sandbox): void {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($sandbox);
});

define('NOSESSION', 1);
define('DOKU_INC', dirname(__DIR__, 4) . '/');
define('DOKU_CONF', $sandbox . '/conf/');
mkdir(DOKU_CONF, 0700);
// Parser defaults are upstream files, not site-local overrides or credentials.
foreach (
    [
        'acronyms.conf',
        'entities.conf',
        'interwiki.conf',
        'mime.conf',
        'scheme.conf',
        'smileys.conf',
        'license.php',
        'mediameta.php'
    ] as $file
) {
    copy(DOKU_INC . 'conf/' . $file, DOKU_CONF . $file);
}
foreach (
    ['pages', 'attic', 'media', 'media_attic', 'meta', 'media_meta', 'cache', 'index', 'locks', 'tmp', 'log'] as $dir
) {
    mkdir($sandbox . '/data/' . $dir, 0700, true);
}

file_put_contents(DOKU_CONF . 'dokuwiki.php', '<?php require DOKU_INC . "conf/dokuwiki.php";');
$settings = [
    'savedir' => $sandbox . '/data',
    'template' => 'reskin',
    'basedir' => '/wiki/',
    'baseurl' => 'http://example.test',
    'useacl' => 1,
    'authtype' => 'authplain',
    'updatecheck' => 0,
    'dnslookups' => 0,
    'breadcrumbs' => 0
];
file_put_contents(DOKU_CONF . 'local.php', '<?php $conf = array_replace($conf, ' . var_export($settings, true) . ');');
file_put_contents(DOKU_CONF . 'users.auth.php', "# Empty fixture user database\n");
file_put_contents(
    DOKU_CONF . 'acl.auth.php',
    "* @ALL 8\ncs:restricted @ALL 0\ncs:secret:* @ALL 0\nen:secret:* @ALL 0\n"
);
$pluginConfig = '<?php ';
foreach (new DirectoryIterator(DOKU_INC . 'lib/plugins') as $plugin) {
    if ($plugin->isDot() || !$plugin->isDir()) {
        continue;
    }
    $name = $plugin->getFilename();
    $pluginConfig .=
        '$plugins[' .
        var_export($name, true) .
        '] = ' .
        (in_array($name, ['authplain', 'projectcard'], true) ? '1' : '0') .
        ';';
}
file_put_contents(DOKU_CONF . 'plugins.local.php', $pluginConfig);

$_SERVER['SCRIPT_NAME'] = '/wiki/doku.php';
$_SERVER['PHP_SELF'] = '/wiki/doku.php';
$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SESSION = [];
require DOKU_INC . 'inc/init.php';
auth_setup();
require DOKU_INC . 'lib/tpl/reskin/inc/bootstrap.php';

/** What the translation plugin's translateui does in production: the UI language follows the page. */
function setUiLanguage(string $language): void
{
    global $conf;
    $conf['lang'] = $language;
    $plugin = plugin_load('syntax', 'projectcard');
    if ($plugin) {
        (fn () => ([$this->localised, $this->lang] = [false, []]))->call($plugin);
    }
}

/** Write only to this process's disposable page store. */
function fixturePage(string $id, string $source): void
{
    global $conf;
    $path = $conf['datadir'] . '/' . str_replace(':', '/', $id) . '.txt';
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    file_put_contents($path, $source);
}

function fixtureRequest(string $id, array $params = []): void
{
    global $ID, $ACT, $INPUT, $INFO, $REV, $DATE_AT;
    $ID = $id;
    $ACT = 'show';
    $REV = 0;
    $DATE_AT = '';
    $_GET = array_replace($_GET, ['id' => $id, 'article' => ''], $params);
    $_REQUEST = $_GET;
    $INPUT = new \dokuwiki\Input\Input();
    $INFO = pageinfo();
}

/** Include actual presentation with its documented DokuWiki integration globals. */
function renderTemplate(string $file, string $instance = 'desktop'): string
{
    global $ID, $ACT, $conf, $lang, $INPUT, $INFO;
    $reskinSidebarInstance = $instance;
    ob_start();
    try {
        require DOKU_INC . 'lib/tpl/reskin/' . $file;
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function xpathFor(string $html): DOMXPath
{
    $previous = libxml_use_internal_errors(true);
    try {
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        return new DOMXPath($doc);
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}
