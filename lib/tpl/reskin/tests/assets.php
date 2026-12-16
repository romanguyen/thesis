<?php

/** CSS/JS selection and ComboStrap output filtering. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$sharedCss = [
    'vendor/bootstrap/bootstrap.min.css',
    'vendor/bootstrap-icons/bootstrap-icons.min.css',
    'css/tokens.css',
    'css/bootstrap-overrides.css',
    'css/dokuwiki.css',
    'css/components.css',
    'css/home.css'
];
foreach (['top', 'left', 'metacentrum'] as $skin) {
    // rendered frames
    $paths = reskin_css_paths($skin);
    $expectedCss =
        $skin === 'metacentrum'
            ? [
                'vendor/bootstrap/bootstrap.min.css',
                'vendor/metacentrum/tokens.css',
                'vendor/metacentrum/foundation.css',
                'vendor/metacentrum/components.css',
                'css/layouts/metacentrum.css'
            ]
            : array_merge($sharedCss, $skin === 'left' ? ['css/frames/left.css'] : []);
    assertSame(
        $expectedCss,
        $paths,
        'Shared CSS order and one selected layout; MetaCentrum loads no shared file: ' . $skin
    );
    foreach ($paths as $path) {
        assertSame(true, is_file(DOKU_INC . 'lib/tpl/reskin/' . $path), 'Selected stylesheet exists: ' . $path);
    }
}
assertSame(reskin_css_paths('top'), reskin_css_paths('invalid'), 'Asset selection normalizes invalid layout');
// MetaCentrum takes colours only from --mc-*/--cds-* tokens; comments, data-URI icons and token names aside.
$designCss = preg_replace(
    ['~/\*.*?\*/~s', '~url\("data:[^"]*"\)~', '~--(?:mc|cds)-[\w-]+~'],
    '',
    (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/css/layouts/metacentrum.css')
);
preg_match_all(
    '~#[0-9a-f]{3,8}\b(?=[^{}]*[;}])|\b(?:rgba?|hsla?|oklch|color-mix)\(|:[^;{}]*\b(?:white|black|red|orange|gr[ae]y)\b(?=[^{}]*;)|--reskin-(?!alert-icon)~i',
    $designCss,
    $literals
);
assertSame([], $literals[0], 'MetaCentrum stylesheet has no literal colour and no CESNET token');
assertSame(false, str_contains($designCss, 'data-theme'), 'MetaCentrum style is light only');

// style.ini is the one source of the brand palette: css/palette.less (compiled by css.php) turns it into --reskin-brand-*,
// css/tokens.css and the Bootstrap 5 theme only refer to those names.
$styleIniAll = parse_ini_file(DOKU_INC . 'lib/tpl/reskin/style.ini', true);
$styleIni = $styleIniAll['replacements'];
assertSame(
    'all',
    $styleIniAll['stylesheets']['css/palette.less'] ?? null,
    'style.ini compiles the palette for all media'
);
$paletteLess = (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/css/palette.less');
preg_match_all('~(--reskin-brand-[\w-]+):~', $paletteLess, $paletteNames);
$paletteKeys = array_filter(
    array_keys($styleIni),
    static fn ($k) => str_starts_with($k, '__brand_') || in_array($k, ['__theme_color__', '__link__'], true)
);
foreach ($paletteKeys as $key) {
    assertSame(
        1,
        preg_match('~@ini_' . preg_quote(trim($key, '_'), '~') . '\b~', $paletteLess),
        "css/palette.less uses style.ini {$key}"
    );
}
$tokensCss = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/css/tokens.css'));
$themeCss = preg_replace(
    '~/\*.*?\*/~s',
    '',
    (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/combo-theme/bootstrap5/theme.css')
);
preg_match_all('~var\((--reskin-brand-[\w-]+)\)~', $tokensCss . $themeCss, $usedNames);
foreach (array_unique($usedNames[1]) as $name) {
    assertSame(true, in_array($name, $paletteNames[1], true), "css/palette.less defines {$name}");
}
// Every project stylesheet, script and page shell outside style.ini/palette.less (vendor/, img/ and tests/ excluded).
$projectSources = array_merge(
    glob(
        DOKU_INC .
            'lib/tpl/reskin/{css,css/frames,css/layouts,js,partials,combo-theme/bootstrap5,combo-theme/bootstrap5/pages/partials}/*.{css,js,php,hbs}',
        GLOB_BRACE
    ),
    glob(DOKU_INC . 'lib/tpl/reskin/*.php')
);
assertSame(true, count($projectSources) > 30, 'The palette scan reads the project sources');
$projectText = '';
foreach ($projectSources as $source) {
    $projectText .= preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($source)) . "\n";
}
foreach ($paletteKeys as $key) {
    $hex = strtolower($styleIni[$key]);
    $rgb = implode(',\s*', sscanf($hex, '#%02x%02x%02x'));
    assertSame(
        0,
        preg_match('~' . preg_quote($hex, '~') . '\b|\b' . $rgb . '\b~i', $projectText),
        "No copy of the palette value {$key} outside style.ini"
    );
}
preg_match_all('~(--[\w-]+):\s*([^;]+);~', explode('[data-bs-theme="dark"]', $tokensCss)[0], $tokenMatches);
$tokens = array_combine($tokenMatches[1], $tokenMatches[2]);
$resolve = static function (string $name) use (&$resolve, $tokens): string {
    if (str_starts_with($name, '--reskin-brand-')) {
        return "var({$name})";
    }
    return preg_match('~^var\((--[\w-]+)\)$~', $tokens[$name], $m) ? $resolve($m[1]) : $tokens[$name];
};
foreach (
    [
        '__text__' => '--bs-body-color',
        '__background__' => '--bs-body-bg',
        '__background_alt__' => '--bs-tertiary-bg',
        '__border__' => '--bs-border-color',
        '__text_alt__' => '--mc-color-base-grey',
        '__text_neu__' => '--cesnet-light-grey',
        '__background_neu__' => '--mc-table-header-sorted'
    ] as $replacement => $token
) {
    assertSame($styleIni[$replacement], $resolve($token), "style.ini {$replacement} equals {$token}");
}
assertSame(
    'var(--reskin-brand-400)',
    $resolve('--bs-primary'),
    'Bootstrap primary is the palette 400 shade (style.ini __theme_color__)'
);
assertSame(
    'var(--reskin-brand-700)',
    $resolve('--bs-link-color'),
    'Bootstrap link colour is the palette 700 shade (style.ini __link__)'
);
foreach (explode('[data-bs-theme="dark"]', $tokensCss) as $mode => $block) {
    preg_match_all('~(--bs-[\w-]+)-rgb:\s*([^;]+);~', $block, $rgb);
    assertSame(true, count($rgb[1]) > 3, 'tokens.css defines colour triplets in each mode');
    foreach ($rgb[1] as $i => $token) {
        preg_match('~' . preg_quote($token, '~') . ':\s*(?:var\(([\w-]+)\)|(#[0-9a-f]{6}));~', $block, $value);
        $colour = $value[1] !== '' ? $resolve($value[1]) : $value[2];
        $expected = preg_match('~^var\((--reskin-brand-[\w-]+)\)$~', $colour, $shade)
            ? "var({$shade[1]}-rgb)" // brand triplets come from css/palette.less, matching the colour's shade
            : implode(', ', sscanf($colour, '#%02x%02x%02x'));
        assertSame($expected, $rgb[2][$i], "{$token}-rgb matches its colour, mode {$mode}");
    }
}
foreach (array_merge(reskin_css_paths('left'), ['js/theme.js']) as $path) {
    assertSame(
        0,
        preg_match('~data-theme(?!-toggle)~', (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/' . $path)),
        'Colour modes use data-bs-theme only: ' . $path
    );
}
assertSame(
    1,
    preg_match(
        '~^(?:/\*.*?\*/\s*)?@import url\("\.\./\.\./css/tokens\.css"\);~s',
        (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/combo-theme/bootstrap5/theme.css')
    ),
    'Bootstrap 5 theme imports the shared tokens before any rule'
);
assertSame(
    1,
    substr_count(
        (string) file_get_contents(
            DOKU_INC . 'lib/tpl/reskin/combo-theme/bootstrap5/pages/partials/bootstrap5-page.hbs'
        ),
        'src="lib/tpl/reskin/js/variant-links.js"'
    ),
    'Bootstrap 5 theme loads the shared variant link script'
);
assertSame(
    1,
    substr_count(
        (string) file_get_contents(
            DOKU_INC . 'lib/tpl/reskin/combo-theme/bootstrap5/pages/partials/bootstrap5-page.hbs'
        ),
        'src="lib/tpl/reskin/js/theme.js"'
    ),
    'Bootstrap 5 theme loads the shared colour-mode toggle'
);
assertSame(
    0,
    substr_count(
        (string) file_get_contents(DOKU_INC . 'lib/tpl/reskin/combo-theme/bootstrap5/theme.js'),
        'localStorage'
    ),
    'The Bootstrap 5 theme script keeps no second colour-mode toggle'
);

// Form classes (inc/form-classes.php): only class attributes change, on fields and buttons, never on their labels.
$classForm = static function (): dokuwiki\Form\Form {
    $form = new dokuwiki\Form\Form(['id' => 'dw__fixture']);
    $form->setHiddenField('keep', 'hidden value');
    $form->addTextInput('u', 'Name')->id('focus__this')->addClass('edit');
    $form->addPasswordInput('p', 'Password');
    $form->addCheckbox('r', 'Remember');
    $form->addDropdown('d', ['a' => 'A'], 'Pick');
    $form->addTextarea('wikitext')->id('wiki__text')->addClass('edit');
    $form->addButton('do[save]', 'Save')->attr('type', 'submit');
    $form->addButton('do[cancel]', 'Cancel')->attr('type', 'submit');
    $form->addButton('x', 'Tool')->attr('type', 'button');
    return $form;
};
$plain = $classForm()->toHTML();
$classed = $classForm();
reskin_form_classes((object) ['name' => 'FORM_LOGIN_OUTPUT', 'data' => $classed]);
$classed = $classed->toHTML();
$withoutClasses = static fn (string $html): string => preg_replace('/ class="[^"]*"/', '', $html);
assertSame($withoutClasses($plain), $withoutClasses($classed), 'Form hooks change class attributes only');
$formXpath = xpathFor($classed);
foreach (
    [
        '//input[@name="u" and @class="edit form-control"]',
        '//input[@name="p" and @class="form-control"]',
        '//input[@name="r" and @class="form-check-input"]',
        '//select[@class="form-select"]',
        '//textarea[@class="edit form-control font-monospace"]',
        '//button[@name="do[save]" and @class="btn btn-primary"]',
        '//button[@name="do[cancel]" and @class="btn btn-outline-secondary"]',
        '//button[@name="x" and @class="btn btn-outline-secondary"]'
    ] as $query
) {
    assertSame(1, $formXpath->query($query)->length, 'Bootstrap form class: ' . $query);
}
assertSame(0, $formXpath->query('//label[contains(@class,"form-")]')->length, 'Labels do not inherit field classes');
reskin_form_classes((object) ['name' => 'FORM_LOGIN_OUTPUT', 'data' => 'legacy']);

$assetRoot = $sandbox . '/asset-fixtures';
mkdir($assetRoot);
file_put_contents($assetRoot . '/first.css', '/* First */');
file_put_contents($assetRoot . '/second.css', '/* Second */');
touch($assetRoot . '/first.css', 100);
touch($assetRoot . '/second.css', 200);
clearstatcache();
assertSame(
    '/wiki/lib/tpl/reskin/first.css?v=100',
    reskin_local_asset('first.css', '/wiki/lib/tpl/reskin/', $assetRoot)['url'],
    'Asset URLs preserve installation base'
);
$second = reskin_local_asset('second.css', '/wiki/lib/tpl/reskin/', $assetRoot)['url'];
touch($assetRoot . '/first.css', 300);
clearstatcache();
assertSame(
    '/wiki/lib/tpl/reskin/first.css?v=300',
    reskin_local_asset('first.css', '/wiki/lib/tpl/reskin/', $assetRoot)['url'],
    'Changed child asset gets its own version'
);
assertSame(
    $second,
    reskin_local_asset('second.css', '/wiki/lib/tpl/reskin/', $assetRoot)['url'],
    'Other child asset version stays independent'
);
assertSame(
    '/wiki/lib/tpl/reskin/missing.css?v=1',
    reskin_local_asset('missing.css', '/wiki/lib/tpl/reskin/', $assetRoot)['url'],
    'Unavailable file timestamp has stable fallback'
);

// Vendored files stay byte-identical to the pinned releases (their published SRI hashes, vendor/README.md).
foreach (
    [
        'vendor/bootstrap/bootstrap.min.css' => 'sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB',
        'vendor/bootstrap/bootstrap.bundle.min.js' =>
            'FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI',
        'vendor/bootstrap-icons/bootstrap-icons.min.css' =>
            'XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+'
    ] as $path => $sri
) {
    assertSame(
        $sri,
        base64_encode(hash_file('sha384', DOKU_INC . 'lib/tpl/reskin/' . $path, true)),
        'Vendored file matches its pinned release: ' . $path
    );
}
foreach (['top', 'left', 'metacentrum'] as $style) {
    $variant = reskin_layout_variant(
        $style === 'metacentrum' ? '' : $style,
        $style === 'metacentrum' ? 'metacentrum' : 'cesnet'
    );
    assertSame(
        [],
        array_filter(
            array_column(reskin_stylesheet_assets($variant), 'url'),
            static fn (string $url): bool => str_contains($url, '://')
        ),
        'No third-party stylesheet: ' . $style
    );
}

fixtureRequest('cs:start');
$context = reskin_page_context(reskin_request_state());
$expectedScripts = array_merge(
    ['vendor/bootstrap/bootstrap.bundle.min.js'],
    $context['variant']['style'] === 'metacentrum'
        ? ['js/variant-links.js', 'js/search.js', 'js/header.js']
        : ['js/theme.js', 'js/variant-links.js', 'js/search.js', 'js/header.js']
);
if ($context['variant']['style'] === 'metacentrum') {
    array_push($expectedScripts, 'js/design-header.js', 'js/forms.js');
}
$expectedScripts[] = 'js/page-toc.js';
if ($context['variant']['style'] !== 'metacentrum' && $context['show']['top_navigation']) {
    $expectedScripts[] = 'js/topnav-overflow.js';
}
if ($context['variant']['style'] !== 'metacentrum') {
    $expectedScripts[] = 'js/story-slider.js';
}
assertSame(
    $expectedScripts,
    reskin_script_paths($context, true),
    'Home scripts retain feature order and late TOC applicability'
);
fixtureRequest('cs:ordinary');
$context = reskin_page_context(reskin_request_state());
$expectedScripts = array_merge(
    ['vendor/bootstrap/bootstrap.bundle.min.js'],
    $context['variant']['style'] === 'metacentrum'
        ? ['js/variant-links.js', 'js/search.js', 'js/header.js']
        : ['js/theme.js', 'js/variant-links.js', 'js/search.js', 'js/header.js']
);
if ($context['variant']['style'] === 'metacentrum') {
    array_push($expectedScripts, 'js/design-header.js', 'js/forms.js');
}
if ($context['variant']['style'] !== 'metacentrum' && $context['show']['top_navigation']) {
    $expectedScripts[] = 'js/topnav-overflow.js';
}
assertSame(
    $expectedScripts,
    reskin_script_paths($context, false),
    'Ordinary pages do not load slider/hardware scripts'
);
fixtureRequest('cs:resources:hardware:start');
$request = reskin_request_state();
$request['action'] = 'edit';
$context = reskin_page_context($request);
$expectedScripts = array_merge(
    ['vendor/bootstrap/bootstrap.bundle.min.js'],
    $context['variant']['style'] === 'metacentrum'
        ? ['js/variant-links.js', 'js/search.js', 'js/header.js']
        : ['js/theme.js', 'js/variant-links.js', 'js/search.js', 'js/header.js']
);
if ($context['variant']['style'] === 'metacentrum') {
    array_push($expectedScripts, 'js/design-header.js', 'js/forms.js');
}
if ($context['variant']['style'] !== 'metacentrum' && $context['show']['top_navigation']) {
    $expectedScripts[] = 'js/topnav-overflow.js';
}
$expectedScripts[] = 'js/hardware-drawer.js';
assertSame(
    $expectedScripts,
    reskin_script_paths($context, false),
    'Hardware action keeps its drawer and shared header enhancement'
);
$scripts = reskin_script_assets($context, false);
assertSame(
    'vendor/bootstrap/bootstrap.bundle.min.js',
    $scripts[0]['path'],
    'Bootstrap bundle precedes local enhancement scripts'
);

// Combo guards (inc/combo.php): reskin owns Bootstrap and the page shell; combo output with no setting is filtered out.
// Fake events keep this independent of whether the combo plugin is installed or enabled.
$headEvent = (object) [
    'data' => [
        'link' => [
            ['rel' => 'stylesheet', 'href' => '/lib/exe/css.php'],
            [
                'class' => 'snippet-bootstrap-cs',
                'rel' => 'stylesheet',
                'href' => 'https://cdn.jsdelivr.net/npm/bootstrap@5.0.1/dist/css/bootstrap.min.css'
            ],
            ['class' => 'snippet-other-cs', 'rel' => 'stylesheet', 'href' => '/combo.css']
        ],
        'script' => [
            [
                'class' => 'snippet-bootstrap-cs',
                'src' => 'https://cdn.jsdelivr.net/npm/@popperjs/core@2.9.2/dist/umd/popper.min.js'
            ],
            [
                'class' => 'snippet-bootstrap-cs',
                'src' => 'https://cdn.jsdelivr.net/npm/bootstrap@5.0.1/dist/js/bootstrap.min.js'
            ],
            ['class' => 'snippet-combo-cs', 'src' => '/combo.min.js'],
            '_data' => ''
        ],
        'meta' => [
            ['name' => 'description', 'content' => 'kept'],
            ['name' => 'generator', 'content' => 'ComboStrap'],
            ['name' => 'twitter:creator', 'content' => '@x'],
            ['property' => 'og:url', 'content' => 'u'],
            ['http-equiv' => 'content-security-policy', 'content' => 'block-all-mixed-content'],
            ['name' => 'application-name', 'content' => 'Thesis']
        ]
    ]
];
reskin_drop_combo_head_entries($headEvent);
assertSame(
    ['/lib/exe/css.php', '/combo.css'],
    array_column($headEvent->data['link'], 'href'),
    'Combo guard drops only combo Bootstrap CSS'
);
assertSame(
    ['/combo.min.js'],
    array_column($headEvent->data['script'], 'src'),
    'Combo guard drops combo Bootstrap and Popper scripts, keeps component scripts'
);
assertSame(
    ['description'],
    array_column($headEvent->data['meta'], 'name'),
    'Combo guard drops generator, social, app-name and CSP meta, keeps the rest'
);

if (!class_exists('ComboStrap\\BacklinkMenuItem', false)) {
    eval('namespace ComboStrap; class BacklinkMenuItem {} class QualityMenuItem {}');
}
$nativeEdit = new \dokuwiki\Menu\Item\Edit();
$menuEvent = (object) [
    'data' => [
        'view' => 'page',
        'items' => [$nativeEdit, new \ComboStrap\QualityMenuItem(), new \ComboStrap\BacklinkMenuItem()]
    ]
];
reskin_drop_combo_menu_items($menuEvent);
assertSame(2, count($menuEvent->data['items']), 'Combo guard drops combo page-menu items');
assertSame(true, $menuEvent->data['items'][0] === $nativeEdit, 'Combo guard keeps native menu items in order');
assertSame(
    true,
    $menuEvent->data['items'][1] instanceof \dokuwiki\Menu\Item\Backlink,
    'Combo guard restores the native Backlink item'
);

$seceditNative = new class () {
    public $data = ['name' => 'Edit', 'secid' => 2, 'target' => 'section'];
    public $result = null;
    public $prevented = false;
    public function preventDefault()
    {
        $this->prevented = true;
    }
};
$seceditCombo = new class () {
    public $data = ['name' => 'Edit', 'target' => 'section'];
    public $result = null;
    public $prevented = false;
    public function preventDefault()
    {
        $this->prevented = true;
    }
};
reskin_drop_combo_secedit_button($seceditNative);
reskin_drop_combo_secedit_button($seceditCombo);
assertSame(false, $seceditNative->prevented, 'Combo guard keeps native section-edit buttons');
assertSame(
    [true, ''],
    [$seceditCombo->prevented, $seceditCombo->result],
    'Combo guard drops section-edit buttons without secid'
);

$cssEvent = (object) [
    'data' => [
        'link' => [
            [
                'rel' => 'stylesheet',
                'href' => '/lib/exe/css.php?t=reskin&tseed=1&ano&minimal-front&combo-theme-enabled'
            ],
            ['rel' => 'stylesheet', 'href' => '/lib/exe/css.php?t=reskin&tseed=1&ano']
        ]
    ]
];
reskin_drop_combo_head_entries($cssEvent);
assertSame(
    ['/lib/exe/css.php?t=reskin&tseed=1', '/lib/exe/css.php?t=reskin&tseed=1'],
    array_column($cssEvent->data['link'], 'href'),
    'Combo guard restores the full css.php request for anonymous visitors'
);
$tocEvent = (object) ['data' => [['hid' => 'native', 'title' => 'T', 'type' => 'ul', 'level' => 1]]];
reskin_keep_native_toc($tocEvent, 'save');
$tocEvent->data = [['hid' => 'enstart']];
reskin_keep_native_toc($tocEvent, 'restore');
assertSame('native', $tocEvent->data[0]['hid'], 'Combo guard restores the native TOC after combo replaced it');

$snippetEvent = (object) [
    'data' => [
        'xhtml',
        '<p>a</p><script class="snippet-backlink-cs">x()</script><script class="snippet-metadata-cs" src="/m.js" crossorigin="anonymous" defer=""></script><script class="snippet-carrousel-cs" src="/c.js"></script><p>b</p>'
    ]
];
reskin_drop_combo_menu_snippets($snippetEvent);
assertSame(
    '<p>a</p><script class="snippet-carrousel-cs" src="/c.js"></script><p>b</p>',
    $snippetEvent->data[1],
    'Combo guard drops only the menu-item snippet scripts from the page body'
);

// Combo scope (inc/plugin-controller.php): combo runs only for demo pages, the Bootstrap 5 style and its own routes.
assertSame(
    [true, true, true, true, true, true, true, false, false, false, false],
    [
        reskin_combo_scope_matches('en:demo:bootstrap5'),
        reskin_combo_scope_matches('cs:demo:bootstrap5'),
        reskin_combo_scope_matches('demo:x'),
        reskin_combo_scope_matches('start', 'combo'),
        reskin_combo_scope_matches('start', 'combo-theme'),
        reskin_combo_scope_matches('start', '', 'combo_x'),
        reskin_combo_scope_matches('', '', '', true),
        reskin_combo_scope_matches('en:start'),
        reskin_combo_scope_matches('en:demonstration:x'),
        reskin_combo_scope_matches('en:news:demo'),
        reskin_combo_scope_matches('start', 'media')
    ],
    'Combo components are limited to demo pages and its own routes'
);
assertSame(
    [true, true, true, false, false, false, false, false, false, false],
    [
        reskin_combo_style_matches('en:start', 'bootstrap5', '', false),
        reskin_combo_style_matches('cs:faq:start', 'bootstrap5', 'show', false),
        reskin_combo_style_matches('en:demo:bootstrap5', 'bootstrap5', '', false),
        reskin_combo_style_matches('en:start', 'cesnet', '', false),
        reskin_combo_style_matches('en:start', 'metacentrum', '', false),
        reskin_combo_style_matches('en:start', 'bootstrap5', 'edit', false),
        reskin_combo_style_matches('en:start', 'bootstrap5', ['edit' => 1], false),
        reskin_combo_style_matches('en:start', 'bootstrap5', '', true),
        reskin_combo_style_matches('start', 'bootstrap5', '', false),
        reskin_combo_style_matches('de:start', 'bootstrap5', '', false)
    ],
    'Bootstrap 5 style renders only shown current localized pages through combo'
);
// Read guard that runs before combo (inc/plugin-controller.php): an unreadable page never reaches combo's theme, and
// combo's ajax fetchers, which check no permissions, are refused.
global $ID, $INPUT;
$savedId = $ID;
$guardStops = [];
foreach (['en:secret:page', 'en:start'] as $ID) {
    $act = 'show';
    $guardEvent = new \dokuwiki\Extension\Event('ACTION_ACT_PREPROCESS', $act);
    reskin_combo_require_read($guardEvent);
    $guardStops[] = !$guardEvent->mayPropagate();
}
$ID = $savedId;
foreach ([['fetcher' => 'page', 'id' => 'en:secret:page'], ['call' => 'combo-meta-manager']] as $params) {
    foreach ($params as $key => $value) {
        $INPUT->set($key, $value);
    }
    $call = 'combo';
    $guardEvent = new \dokuwiki\Extension\Event('AJAX_CALL_UNKNOWN', $call);
    reskin_combo_refuse_ajax_fetchers($guardEvent);
    $guardStops[] = !$guardEvent->mayPropagate();
    foreach ($params as $key => $value) {
        $INPUT->remove($key);
    }
}
assertSame(
    [true, false, true, false],
    $guardStops,
    'Combo is skipped for unreadable pages and its ajax fetchers are refused'
);
$styleSettings = reskin_combo_style_settings('cs:faq:start');
assertSame(
    ['cs', 1, RESKIN_COMBO_THEME, '5.3.8 - bootstrap', 1],
    [
        $styleSettings['lang'],
        $styleSettings['plugin']['combo-conf-001'],
        $styleSettings['plugin']['combo-conf-005'],
        $styleSettings['plugin']['bootstrapVersionStylesheet'],
        $styleSettings['plugin']['privateRailbar']
    ],
    'Bootstrap 5 style turns on the combo theme system with the project theme and the page language'
);
assertSame(
    true,
    is_file(DOKU_INC . 'lib/tpl/reskin/combo-theme/' . RESKIN_COMBO_THEME . '/pages/templates/holy.hbs'),
    'Tracked combo theme source exists'
);
$cacheEvent = (object) [
    'data' => (object) ['key' => 'page', 'ext' => '.xhtml', 'cache' => 'x', 'mode' => 'xhtml', 'page' => 'cs:page']
];
reskin_separate_combo_parser_cache($cacheEvent);
reskin_separate_combo_parser_cache($cacheEvent);
assertSame('page|combo', $cacheEvent->data->key, 'Combo parser cache key is suffixed once');
$metaEvent = new class () {
    public $data;
    public $result = null;
    public $prevented = false;
    public function preventDefault()
    {
        $this->prevented = true;
    }
};
$metaEvent->data = (object) [
    'key' => 'meta',
    'ext' => '.metadata',
    'cache' => 'x',
    'mode' => 'metadata',
    'page' => 'cs:meta-fixture'
];
io_saveFile(metaFN('cs:meta-fixture', '.meta'), serialize(['current' => [], 'persistent' => []]));
reskin_separate_combo_parser_cache($metaEvent);
assertSame(
    [true, true, 'meta'],
    [$metaEvent->prevented, $metaEvent->result, $metaEvent->data->key],
    'Combo requests reuse shared metadata instead of re-rendering it in combo mode'
);
$metaEvent->data = (object) [
    'key' => 'new',
    'ext' => '.metadata',
    'cache' => 'x',
    'mode' => 'metadata',
    'page' => 'cs:no-meta-yet'
];
$metaEvent->prevented = false;
reskin_separate_combo_parser_cache($metaEvent);
assertSame(
    [false, 'new|combo'],
    [$metaEvent->prevented, $metaEvent->data->key],
    'Missing metadata renders under the separate combo marker'
);
$guardHandler = (new ReflectionClass(\dokuwiki\Extension\EventHandler::class))->newInstanceWithoutConstructor();
(new action_plugin_reskincombo())->register($guardHandler);
assertSame(
    true,
    $guardHandler->hasHandlerForEvent('PARSER_CACHE_USE'),
    'Combo requests register the cache guard at plugin-load time'
);
assertSame(
    [true, true],
    [
        $guardHandler->hasHandlerForEvent('TPL_METAHEADER_OUTPUT'),
        $guardHandler->hasHandlerForEvent('RENDERER_CONTENT_POSTPROCESS')
    ],
    'Combo requests register the local-library and video-title hooks'
);

// Combo's hard-coded CDN libraries come from vendor/ (inc/combo.php, vendor/README.md): same bytes as combo's SRI pins.
$comboSri = [
    'https://cdn.jsdelivr.net/npm/anchor-js@4.3.0/anchor.min.js' => [
        'vendor/anchor-js/anchor.min.js',
        'sha256-LGOWMG4g6/zc0chji4hZP1d8RxR2bPvXMzl/7oPZqjs=',
        'lib/plugins/combo/ComboStrap/HeadingTag.php'
    ],
    'https://cdn.jsdelivr.net/npm/@glidejs/glide@3.5.2/dist/glide.min.js' => [
        'vendor/glide/glide.min.js',
        'sha256-cXguqBvlUaDoW4nGjs4YamNC2mlLGJUOl64bhts/ztU=',
        'lib/plugins/combo/resources/snippet/js/carrousel.js'
    ],
    'https://cdn.jsdelivr.net/npm/@glidejs/glide@3.5.2/dist/css/glide.core.min.css' => [
        'vendor/glide/glide.core.min.css',
        'sha256-bmdlmBAVo1Q6XV2cHiyaBuBfe9KgYQhCrfQmoRq8+Sg=',
        'lib/plugins/combo/resources/snippet/js/carrousel.js'
    ]
];
assertSame(
    array_keys($comboSri),
    array_keys(RESKIN_COMBO_LOCAL_LIBRARIES),
    'Every combo CDN library has a pinned local copy'
);
foreach ($comboSri as $url => [$path, $sri, $source]) {
    assertSame(
        $sri,
        'sha256-' . base64_encode(hash_file('sha256', DOKU_INC . 'lib/tpl/reskin/' . $path, true)),
        'Vendored file matches combo\'s SRI hash: ' . $path
    );
    assertSame(
        DOKU_BASE . 'lib/tpl/reskin/' . $path,
        explode('?', (string) reskin_combo_local_library($url))[0],
        'Combo CDN URL maps to its vendored copy: ' . $path
    );
    if (is_file(DOKU_INC . $source)) {
        $sourceText = (string) file_get_contents(DOKU_INC . $source);
        assertSame(
            [true, true],
            [str_contains($sourceText, $url), str_contains($sourceText, $sri)],
            'Installed combo still requests this pinned URL and hash: ' . $path
        );
    }
}
// The combo guards match identifiers combo builds at run time ("snippet-" . $id . "-cs"), so they cannot be grepped in
// combo; pin their sources here so a combo update that renames one fails this suite instead of shipping doubled Bootstrap.
$comboSourcePins = [
    'ComboStrap/Snippet.php' => ['"snippet-" . $snippetId'],
    'ComboStrap/TagAttribute/StyleAttribute.php' => ['const COMBOSTRAP_FIX = "cs";'],
    'ComboStrap/Bootstrap.php' => ['const CANONICAL = "bootstrap";'],
    'ComboStrap/CarrouselTag.php' => ['attachJavascriptFromComponentId("combo-loader")'],
    'ComboStrap/BacklinkMenuItem.php' => [
        'namespace ComboStrap;',
        'class BacklinkMenuItem ',
        'const CANONICAL = "backlink";'
    ],
    'ComboStrap/MetaManagerMenuItem.php' => ['const CANONICAL = "metadata";'],
    'ComboStrap/QualityMenuItem.php' => ['const CANONICAL = "quality";'],
    'action/css.php' => [
        "const ANONYMOUS_KEY = 'ano';",
        'const COMBO_THEME_ENABLED_KEY = "combo-theme-enabled";',
        'const ANONYMOUS_MINIMAL_FRONT_KEY = "minimal-front";'
    ]
];
if (is_dir(DOKU_INC . 'lib/plugins/combo')) {
    foreach ($comboSourcePins as $file => $needles) {
        $sourceText = (string) @file_get_contents(DOKU_INC . 'lib/plugins/combo/' . $file);
        foreach ($needles as $needle) {
            assertSame(
                true,
                str_contains($sourceText, $needle),
                'Installed combo still defines what inc/combo.php filters on: ' . $file . ' ' . $needle
            );
        }
    }
}
$libraryEvent = (object) [
    'data' => [
        'script' => [
            [
                'class' => 'snippet-outline-anchor-cs',
                'src' => 'https://cdn.jsdelivr.net/npm/anchor-js@4.3.0/anchor.min.js',
                'integrity' => 'sha256-LGOWMG4g6/zc0chji4hZP1d8RxR2bPvXMzl/7oPZqjs=',
                'crossorigin' => 'anonymous'
            ],
            ['class' => 'snippet-combo-loader-cs', '_data' => 'var combos;'],
            ['class' => 'snippet-other-cs', 'src' => 'https://example.org/other.js']
        ],
        'link' => [['rel' => 'stylesheet', 'href' => '/combo.css']]
    ]
];
reskin_combo_local_head_libraries($libraryEvent);
$libraryScripts = $libraryEvent->data['script'];
assertSame(
    [
        reskin_combo_local_library('https://cdn.jsdelivr.net/npm/anchor-js@4.3.0/anchor.min.js'),
        'sha256-LGOWMG4g6/zc0chji4hZP1d8RxR2bPvXMzl/7oPZqjs=',
        RESKIN_COMBO_LOCAL_LOADER_CLASS,
        'https://example.org/other.js',
        '/combo.css'
    ],
    [
        $libraryScripts[0]['src'],
        $libraryScripts[0]['integrity'],
        $libraryScripts[2]['class'] ?? null,
        $libraryScripts[3]['src'] ?? null,
        $libraryEvent->data['link'][0]['href']
    ],
    'Head: local anchor-js with its SRI hash, the loader map right after combo\'s loader, other entries unchanged'
);
$libraryContent = (object) [
    'data' => [
        'xhtml',
        '<script class="snippet-outline-anchor-cs" src="https://cdn.jsdelivr.net/npm/anchor-js@4.3.0/anchor.min.js"></script><script class="snippet-combo-loader-cs">var combos;</script><script src="/c.js"></script>'
    ]
];
reskin_combo_local_content_libraries($libraryContent);
reskin_combo_local_content_libraries($libraryContent);
assertSame(
    [0, 1, 1],
    [
        substr_count($libraryContent->data[1], 'cdn.jsdelivr.net/npm/anchor-js'),
        substr_count($libraryContent->data[1], RESKIN_COMBO_LOCAL_LOADER_CLASS),
        substr_count(
            $libraryContent->data[1],
            'var combos;</script><script class="' . RESKIN_COMBO_LOCAL_LOADER_CLASS . '">'
        )
    ],
    'Content snippets: local anchor-js and one loader map after combo\'s loader, also when run twice'
);

// vshare frames (inc/video-frames.php) get their embed title as accessible name.
assertSame(
    [
        '<iframe src="//v" class="vshare vshare__none" data-domain="v" title="A &amp; B"><h3>A &amp; B</h3></iframe>',
        '<iframe title="Own" class="vshare"><h3>A</h3></iframe>',
        '<iframe class="vshare"><h3></h3></iframe>'
    ],
    [
        reskin_title_video_frames(
            '<iframe src="//v" class="vshare vshare__none" data-domain="v"><h3>A &amp; B</h3></iframe>'
        ),
        reskin_title_video_frames('<iframe title="Own" class="vshare"><h3>A</h3></iframe>'),
        reskin_title_video_frames('<iframe class="vshare"><h3></h3></iframe>')
    ],
    'Video frames take the embed title once; own titles and untitled embeds stay unchanged'
);

// Bootstrap 5 style homepage heading: never added to a page that has an H1 or to other pages.
global $ID;
$savedId = $ID;
foreach (['en:start' => '<h1>Own</h1>', 'en:about:start' => '<p>x</p>'] as $headingId => $headingDoc) {
    $ID = $headingId;
    $headingEvent = (object) ['data' => ['xhtml', $headingDoc]];
    reskin_combo_style_home_heading($headingEvent);
    assertSame(
        $headingDoc,
        $headingEvent->data[1],
        'Bootstrap 5 homepage H1 is added only where none exists: ' . $headingId
    );
}
$ID = $savedId;
