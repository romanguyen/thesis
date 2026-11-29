<?php
if (!defined('DOKU_INC')) die();
/** @var array{content_html:string,tagline:string,copyright:string,asset_base:string} $model Contact details come only from the localized `footer` page. */
?>
<div class="reskin-design-footer" data-design-footer>
    <mc-footer>
        <div slot="info" class="reskin-design-footer-info">
            <p><?php echo hsc($model['tagline']); ?></p>
            <?php if ($model['content_html'] !== '') : ?>
                <div class="reskin-footer-wiki"><?php echo $model['content_html']; ?></div>
            <?php endif; ?>
            <p><a href="https://pki.cesnet.cz">CESNET PKI</a> · <a href="https://www.egi.eu">EGI.eu</a></p>
        </div>
        <div class="reskin-design-footer-fallback" aria-label="MetaCentrum, CESNET, e-INFRA CZ">
            <a href="https://metacentrum.cz"><img src="<?php echo hsc($model['asset_base']); ?>reference-metacentrum-logo.svg" alt="MetaCentrum"></a>
            <a href="https://www.cesnet.cz"><img src="<?php echo hsc($model['asset_base']); ?>reference-cesnet-logo.svg" alt="CESNET"></a>
            <a href="https://www.e-infra.cz"><img src="<?php echo hsc($model['asset_base']); ?>reference-einfra-logo.svg" alt="e-INFRA CZ"></a>
        </div>
        <span slot="copyright"><?php echo hsc($model['copyright']); ?></span>
    </mc-footer>
</div>
