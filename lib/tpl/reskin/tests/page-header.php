<?php

/** MetaCentrum page header and breadcrumbs. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

fixturePage('en:parity-header:start', "====== Parent heading ======\n");
p_set_metadata('en:parity-header:start', ['title' => 'Parent heading']);
fixtureRequest('en:parity-header:child');
$designVariant = reskin_layout_variant('', 'metacentrum');
$crumbs = reskin_page_breadcrumbs('en:parity-header:child', 'Child <title>', $designVariant);
assertSame('Parent heading', $crumbs[count($crumbs) - 2]['label'], 'Breadcrumb uses the localized real parent title');
assertSame(
    true,
    str_contains($crumbs[count($crumbs) - 2]['url'], 'en%3Aparity-header%3Astart') ||
        str_contains($crumbs[count($crumbs) - 2]['url'], 'en:parity-header:start'),
    'Breadcrumb targets the real parent page'
);
assertSame(['label' => 'Child <title>', 'url' => ''], end($crumbs), 'Current breadcrumb is plain text');
assertSame([], reskin_page_breadcrumbs('en:start', 'Home', $designVariant), 'Home omits breadcrumbs');
$originalAcl = $AUTH_ACL;
try {
    $AUTH_ACL[] = 'en:parity-header:start @ALL 0';
    $denied = reskin_page_breadcrumbs('en:parity-header:child', 'Child', $designVariant);
    assertSame(
        false,
        in_array('Parent heading', array_column($denied, 'label'), true),
        'Denied ancestor labels are not disclosed'
    );
} finally {
    $AUTH_ACL = $originalAcl;
}
$native =
    '<h1 id="native-anchor" class="sectionedit1">Child <em>title</em></h1><div class="level1"><p>Native body</p></div><h1 id="second">Second heading</h1>';
$adapted = reskin_page_content_model('en:parity-header:child', $native, [], $designVariant)['content_html'];
$xpath = xpathFor($adapted);
assertSame(
    1,
    $xpath->query('//header[@class="mc-page-header"]//h1[@id="native-anchor" and @class="sectionedit1"]/em')->length,
    'Page header retains native anchor, editing class and inline title markup'
);
assertSame(
    1,
    $xpath->query('//h1[@id="second" and not(ancestor::header)]')->length,
    'Only the first native H1 is adapted'
);
assertSame(
    true,
    str_contains($adapted, '<div class="level1"><p>Native body</p></div>'),
    'Native body markup remains unchanged'
);
foreach (['top', 'left'] as $alternative) {
    assertSame(
        $native,
        reskin_page_content_model('en:parity-header:child', $native, [], reskin_layout_variant($alternative))[
            'content_html'
        ],
        $alternative . ': original content remains unadapted'
    );
}
$ACT = 'edit';
assertSame(
    $native,
    reskin_page_content_model('en:parity-header:child', $native, [], $designVariant)['content_html'],
    'Native edit/preview paths are not adapted'
);
$ACT = 'show';
