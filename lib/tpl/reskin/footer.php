<?php
if (!defined('DOKU_INC')) die();

// Editors own contact/support details through the localized `footer` wiki page;
// the template keeps the brand, quick links and copyright around that content.
$footerContent = (string) reskin_i18n_include_page('footer');
if (reskin_variant_context()['style'] === 'metacentrum') {
    reskin_render_partial('design-footer', [
        'content_html' => $footerContent,
        'tagline' => reskin_i18n_t('footer_tagline'),
        'copyright' => '© ' . date('Y') . ' CESNET',
        'asset_base' => tpl_basedir() . 'img/',
        'analytics_settings' => $reskinContext['analytics'] ? reskin_i18n_t('analytics_settings') : '',
    ]);
    return;
}
// The footer is black in both colour modes: CESNET manual 3.2 two-colour negative.
$footerLogo = tpl_basedir() . 'img/metacentrum_negative.svg';
?>
<footer class="reskin-footer mt-auto">
    <div class="container-xl">
        <div class="row g-4 reskin-footer-grid">
            <div class="col-12 col-lg-3">
                <a
                    class="reskin-brand d-flex align-items-center text-decoration-none"
                    href="<?php echo hsc(reskin_i18n_link('start')); ?>">
                    <span class="reskin-brand-mark d-inline-flex align-items-center justify-content-center">
                        <img class="reskin-brand-logo" src="<?php echo hsc($footerLogo); ?>" alt="MetaCentrum">
                    </span>
                </a>
                <p class="mt-3 text-body-secondary"><?php echo hsc(reskin_i18n_t('footer_tagline')); ?></p>
            </div>
            <div class="col-6 col-lg-3">
                <h5 class="reskin-footer-title"><?php echo hsc(reskin_i18n_t('quick_links')); ?></h5>
                <ul class="list-unstyled reskin-footer-list">
                    <li><a href="https://www.cesnet.cz" target="_blank" rel="noopener">CESNET</a></li>
                    <li><a href="https://pki.cesnet.cz" target="_blank" rel="noopener">CESNET PKI</a></li>
                    <li><a href="https://www.egi.eu" target="_blank" rel="noopener">EGI.eu</a></li>
                </ul>
            </div>
            <?php // Contact and support details live only in the localized `footer` page. ?>
            <?php if ($footerContent !== '') : ?>
                <div class="col-12 col-lg-6 reskin-footer-content reskin-footer-wiki">
                    <?php echo $footerContent; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="reskin-footer-bottom mt-4 pt-4">
            <div class="d-flex flex-column flex-md-row gap-2 justify-content-between">
                <span>&copy; 1991–<?php echo date('Y'); ?> CESNET, z. s. p. o.</span>
                <?php if ($reskinContext['analytics']) : ?>
                    <?php // Reopens the consent prompt; js/analytics.js reveals it only where the prompt can work. ?>
                    <button
                        type="button"
                        class="reskin-consent-open"
                        data-analytics-consent-slot
                        data-analytics-consent-open
                        hidden><?php echo hsc(reskin_i18n_t('analytics_settings')); ?></button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</footer>
