<?php

declare(strict_types=1);

namespace Bfforms\WordPress;

/**
 * Suggested text for the site's privacy policy (Settings > Privacy > Policy Guide). WordPress leaves the paragraphs
 * with the class "privacy-policy-tutorial" out when the text is copied: they are for the site owner only.
 */
final class Privacy
{
    public static function register(): void
    {
        wp_add_privacy_policy_content('Yoolab Bridged Forms for YOOtheme Pro', wp_kses_post(self::text()));
    }

    private static function text(): string
    {
        $tutorial = '<p class="privacy-policy-tutorial">';

        return $tutorial . esc_html__('This plugin passes what visitors write to your form plugin (Contact Form 7, Gravity Forms, WPForms or Fluent Forms) and keeps no copy. Your form plugin decides what is stored or sent by email: describe that, and for how long you keep it.', 'yoolab-bridged-forms-for-yootheme-pro') . '</p>'
            . $tutorial . esc_html__('If your form plugin uses Cloudflare Turnstile, the page loads it from Cloudflare, which then sees the IP address and technical data of the browser. Say so, and link to https://www.cloudflare.com/turnstile-privacy-policy/', 'yoolab-bridged-forms-for-yootheme-pro') . '</p>'
            . '<p><strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'yoolab-bridged-forms-for-yootheme-pro') . ' </strong>'
            . esc_html__('To protect our forms from automated messages, we count how often a form is sent from the same internet connection. For this we keep a one-way code made from the IP address, not the address itself. It is used for 10 minutes and deleted within about a day.', 'yoolab-bridged-forms-for-yootheme-pro') . '</p>';
    }
}
