<?php

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/** @var \Joomla\CMS\Application\SiteApplication $app */
/** @var \Joomla\Registry\Registry $params */
/** @var string $framework "uikit" or "default" */
/** @var string $privacyUrl address of the privacy policy page, empty if none */
/** @var array{type: string, text: string}|null $result outcome of the last submission without JavaScript, shown once */

$uikit    = ($framework ?? 'default') === 'uikit';
$emailOn  = (int) $params->get('email', 0) === 1;
$tgOn     = (int) $params->get('tg', 0) === 1;
$tgLink   = trim((string) $params->get('link', ''));
$tgShown  = $tgOn && $tgLink !== '';
$moduleId = 'toggle-' . (int) $module->id;
$emailId  = 'newsletter-email-' . (int) $module->id;
$title    = Text::_('MOD_NEWSLETTER_SUBSCRIPTION_TOGGLE');
$action   = htmlspecialchars($formAction, ENT_QUOTES, 'UTF-8');
$tgHref   = htmlspecialchars($tgLink, ENT_QUOTES, 'UTF-8');
$placeholder = htmlspecialchars(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_EMAIL_PLACEHOLDER'), ENT_QUOTES, 'UTF-8');
$consentText = trim((string) $params->get('consent_text', ''));
$consentText = $consentText !== '' ? $consentText : Text::_('MOD_NEWSLETTER_SUBSCRIPTION_CONSENT_DEFAULT');
$privacyLink = trim((string) ($privacyUrl ?? ''));
$consentId   = 'newsletter-consent-' . (int) $module->id;
$privacyHtml = $privacyLink === '' ? '' : ' <a href="' . htmlspecialchars($privacyLink, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">'
    . Text::_('MOD_NEWSLETTER_SUBSCRIPTION_PRIVACY_LINK') . '</a>';
$emailLabel  = htmlspecialchars(Text::_('MOD_NEWSLETTER_SUBSCRIPTION_EMAIL_LABEL'), ENT_QUOTES, 'UTF-8');

$mailSvg = '<svg class="nl-svg" viewBox="0 0 24 24" width="%1$d" height="%1$d" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>';
$closeSvg = '<svg class="nl-svg" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5 5 19"/></svg>';
$tgSvg    = '<svg class="nl-svg tg-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false" fill="currentColor"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>';

$wa = $app->getDocument()->getWebAssetManager();
$wa->registerAndUseScript('mod_newsletter_subscription', 'modules/mod_newsletter_subscription/js/subscribe.js', [], ['defer' => true]);

if (!$uikit) {
    $wa->registerAndUseStyle('mod_newsletter_subscription', 'modules/mod_newsletter_subscription/css/style.css');
}

// Where the outcome of a subscription is shown, inside the pop-up. The region is always present so that screen readers announce what is put into it.
$alertClasses = $uikit
    ? ['success' => 'uk-alert uk-alert-success', 'info' => 'uk-alert uk-alert-primary', 'error' => 'uk-alert uk-alert-danger']
    : ['success' => 'alert alert-success nl-alert', 'info' => 'alert alert-info nl-alert', 'error' => 'alert alert-danger nl-alert'];
$hasResultSuccess = ($result['type'] ?? '') === 'success';
$inline      = (string) $params->get('display', 'modal') === 'inline';
$statusHtml = '<div class="nl-status" id="nl-status-' . (int) $module->id . '" role="status" aria-live="polite" aria-atomic="true"'
    . ' data-class-success="' . $alertClasses['success'] . '" data-class-info="' . $alertClasses['info'] . '" data-class-error="' . $alertClasses['error'] . '">';

if (!empty($result['text'])) {
    $statusHtml .= '<div class="' . ($alertClasses[$result['type']] ?? $alertClasses['info']) . '">'
        . ($uikit ? '<p>' : '') . htmlspecialchars($result['text'], ENT_QUOTES, 'UTF-8') . ($uikit ? '</p>' : '') . '</div>';
}

$statusHtml .= '</div>';
$formAttrs   = ' class="nl-form" data-nl-ajax' . ($hasResultSuccess ? ' hidden' : '');
// nl_hp is a trap for spam bots (hidden from people and assistive technology), nl_ts the signed time the form was made.
$formHidden  = '<input type="hidden" name="nl_module" value="' . (int) $module->id . '">'
    . '<input type="hidden" name="nl_ts" value="' . htmlspecialchars((string) ($formTime ?? ''), ENT_QUOTES, 'UTF-8') . '">'
    . '<div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">'
    . '<input type="text" name="nl_hp" value="" tabindex="-1" autocomplete="off"></div>'
    . HTMLHelper::_('form.token');
$hasResult   = !empty($result['text']);
?>
<?php
/* Content of the form, once per look. It sits in a pop-up (default) or directly in the page ("inline"). */
ob_start();
if ($uikit) : ?>
            <?php if ($emailOn) : ?>
                <p class="uk-margin-small"><?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_INTRO'); ?></p>
                <?php echo $statusHtml; ?>
                <form action="<?php echo $action; ?>" method="post"<?php echo $formAttrs; ?>>
                    <div class="uk-grid-small" uk-grid>
                        <div class="<?php echo $inline ? 'uk-width-1-1' : 'uk-width-expand@s'; ?>">
                            <input type="email" class="uk-input email" name="email" id="<?php echo $emailId; ?>" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" maxlength="190"
                                   aria-label="<?php echo $emailLabel; ?>" placeholder="<?php echo $placeholder; ?>" required>
                        </div>
                        <div class="<?php echo $inline ? 'uk-width-1-1' : 'uk-width-auto@s'; ?>">
                            <button type="submit" name="subscribe" value="1" class="uk-button uk-button-primary uk-width-1-1">
                                <?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_SUBSCRIBE'); ?>
                            </button>
                        </div>
                    </div>
                    <div class="uk-margin-small uk-text-left uk-text-small uk-text-muted">
                        <label for="<?php echo $consentId; ?>"><input type="checkbox" class="uk-checkbox" name="consent" value="1" id="<?php echo $consentId; ?>" required>
                            <?php echo $consentText . $privacyHtml; ?></label>
                    </div>
                    <div class="uk-text-small uk-text-center">
                        <button type="submit" name="unsubscribe" value="1" class="uk-button uk-button-text uk-button-small" formnovalidate>
                            <?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_UNSUBSCRIBE'); ?>
                        </button>
                    </div>
                    <?php echo $formHidden; ?>
                </form>
            <?php endif; ?>
            <?php if ($tgShown) : ?>
                <p class="uk-margin-top uk-margin-small-bottom"><?php echo Text::_($emailOn ? 'MOD_NEWSLETTER_SUBSCRIPTION_TG_PROMPT_OR' : 'MOD_NEWSLETTER_SUBSCRIPTION_TG_PROMPT'); ?></p>
                <a class="uk-button uk-button-default uk-width-1-1" href="<?php echo $tgHref; ?>" target="_blank" rel="noopener">
                    <?php echo $tgSvg; ?>
                    <?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_SUBSCRIBE'); ?>
                </a>
            <?php endif; ?>
<?php else : ?>
        <?php if ($emailOn) : ?>
            <?php echo $statusHtml; ?>
            <form action="<?php echo $action; ?>" method="post"<?php echo $formAttrs; ?>>
                <div class="nl-row">
                    <input type="email" class="email form-control nl-input" name="email" id="<?php echo $emailId; ?>" autocomplete="email" inputmode="email" autocapitalize="off" spellcheck="false" maxlength="190"
                           aria-label="<?php echo $emailLabel; ?>" placeholder="<?php echo $placeholder; ?>" required>
                    <button type="submit" name="subscribe" value="1" class="custom-button btn btn-primary nl-button">
                        <?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_SUBSCRIBE'); ?>
                    </button>
                </div>
                <div class="field consent">
                    <label for="<?php echo $consentId; ?>"><input type="checkbox" class="form-check-input" name="consent" value="1" id="<?php echo $consentId; ?>" required>
                        <?php echo $consentText . $privacyHtml; ?></label>
                </div>
                <div class="field nl-unsub">
                    <button type="submit" name="unsubscribe" value="1" class="link" formnovalidate>
                        <?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_UNSUBSCRIBE'); ?>
                    </button>
                </div>
                <?php echo $formHidden; ?>
            </form>
        <?php endif; ?>
        <?php if ($tgShown) : ?>
            <div class="mar-bot">
                <?php echo Text::_($emailOn ? 'MOD_NEWSLETTER_SUBSCRIPTION_TG_PROMPT_OR' : 'MOD_NEWSLETTER_SUBSCRIPTION_TG_PROMPT'); ?>
            </div>
            <a class="custom-button btn btn-outline-primary nl-button nl-block" href="<?php echo $tgHref; ?>" target="_blank" rel="noopener">
                <?php echo $tgSvg; ?>
                <?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_SUBSCRIBE'); ?>
            </a>
        <?php endif; ?>
<?php endif;
$inner = ob_get_clean();
?>
<?php if ($uikit && $inline) : ?>
<div class="newsletter_subscription newsletter_subscription--uikit newsletter_subscription--inline">
    <div class="uk-card uk-card-default uk-card-body uk-text-center">
        <h3 class="uk-card-title"><?php echo $title; ?></h3>
        <?php echo $inner; ?>
    </div>
</div>
<?php elseif ($uikit) : ?>
<?php /* UIkit (YOOtheme Pro): the pop-up is a UIkit modal, so buttons, fields, colours, dark sections and the sticky header all follow the site design. */ ?>
<div class="newsletter_subscription newsletter_subscription--uikit">
    <a class="uk-button uk-button-primary uk-width-1-1" href="#<?php echo $moduleId; ?>" role="button" uk-toggle><?php echo $title; ?></a>
    <div id="<?php echo $moduleId; ?>" uk-modal<?php echo $hasResult ? ' data-nl-open' : ''; ?>>
        <div class="uk-modal-dialog uk-modal-body uk-width-large uk-text-center">
            <button class="uk-modal-close-default" type="button" uk-close aria-label="<?php echo htmlspecialchars(Text::_('JCLOSE'), ENT_QUOTES, 'UTF-8'); ?>"></button>
            <div class="uk-margin-small"><span uk-icon="icon: mail; ratio: 2"></span></div>
            <h3 class="uk-modal-title uk-margin-small-top"><?php echo $title; ?></h3>
            <?php echo $inner; ?>
        </div>
    </div>
</div>
<?php elseif ($inline) : ?>
<div class="newsletter_subscription nl-inline">
    <div class="wrapper card card-body">
        <div class="content">
            <header><?php echo $title; ?></header>
            <?php if ($emailOn) : ?>
                <p><?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_INTRO'); ?></p>
            <?php endif; ?>
        </div>
        <?php echo $inner; ?>
    </div>
</div>
<?php else : ?>
<?php /* Bootstrap templates (Cassiopeia etc.) and others: Bootstrap classes where available, neutral fallback styles in css/style.css. */ ?>
<div class="newsletter_subscription">
    <input type="checkbox" id="<?php echo $moduleId; ?>"<?php echo $hasResult ? ' checked' : ''; ?>>
    <label for="<?php echo $moduleId; ?>" class="btn btn-primary nl-button nl-block"><?php echo $title; ?></label>
    <div class="wrapper" role="dialog" aria-label="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>">
        <label for="<?php echo $moduleId; ?>" class="cancel-icon" aria-label="<?php echo htmlspecialchars(Text::_('JCLOSE'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $closeSvg; ?></label>
        <div class="icon"><?php echo sprintf($mailSvg, 32); ?></div>
        <div class="content">
            <header><?php echo $title; ?></header>
            <?php if ($emailOn) : ?>
                <p><?php echo Text::_('MOD_NEWSLETTER_SUBSCRIPTION_INTRO'); ?></p>
            <?php endif; ?>
        </div>
        <?php echo $inner; ?>
    </div>
</div>
<?php endif; ?>
