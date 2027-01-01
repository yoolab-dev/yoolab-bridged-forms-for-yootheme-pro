<?php

declare(strict_types=1);

namespace Bfforms\WordPress\Fluent;

use Bfforms\Value;
use FluentForm\App\Helpers\Helper;
use FluentForm\App\Models\Form;
use FluentForm\App\Models\FormMeta;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Services\Form\FormService;

/**
 * FluentFormGateway over Fluent Forms' FormService, which its own editor uses. It leaves the permission check to its
 * callers, so this class asks Fluent Forms itself before every write.
 */
final class WpFluentFormGateway implements FluentFormGateway
{
    /** Key of the form meta (Fluent Forms' own table) that names the layout which writes the form. */
    public const OWNER_META = '_bfforms_owner';

    private const PERMISSION = 'fluentform_forms_manager';

    /** @var array<string, array<string, mixed>> */
    private array $elements = [];

    public function version(): ?string
    {
        return (new WpFluentSource())->version();
    }

    public function get(int $formId): ?array
    {
        $form = Form::find($formId);
        if (!$form instanceof Form) {
            return null;
        }

        return [
            'id' => $formId,
            'title' => Value::text($form->title),
            'data' => Value::map(json_decode(Value::text($form->form_fields), true)),
            'owner' => Value::text(Helper::getFormMeta($formId, self::OWNER_META, '', true)),
            'problem' => self::problem($form, $formId),
        ];
    }

    private static function problem(Form $form, int $formId): string
    {
        $elements = array_map(FluentForm::element(...), FluentForm::flat(Value::maps(Value::map(json_decode(Value::text($form->form_fields), true))['fields'] ?? [])));
        $misc = Value::map(Value::map(get_option('_fluentform_global_form_settings'))['misc'] ?? []);
        $captchas = !empty($misc['autoload_captcha']) ? [Value::text($misc['captcha_type'] ?? '')] : array_intersect(['recaptcha', 'hcaptcha'], $elements);
        $other = array_filter($captchas, static fn(string $type): bool => in_array($type, ['recaptcha', 'hcaptcha'], true) && !Helper::isCaptchaTypeSwitchedOff($type));

        return match (true) {
            $form->status !== 'published' => 'This form is switched off in Fluent Forms: visitors do not see it.',
            Value::int($form->has_payment) === 1 => 'This form takes payments, which only Fluent Forms\' own form can do: place it with the Bridged Form element in embed mode.',
            (bool) Helper::isConversionForm($formId) => 'This is a conversational form, which only Fluent Forms can show: place it with the Bridged Form element in embed mode.',
            $other !== [] => 'Fluent Forms asks for reCAPTCHA or hCaptcha on this form, which is not shown here, so nobody can send it: use Turnstile in Fluent Forms.',
            default => '',
        };
    }

    public function all(): array
    {
        $out = [];
        foreach (Form::orderBy('title', 'ASC')->get() as $form) {
            if ($this->canEdit(Value::int($form->id))) {
                $out[] = ['id' => Value::text($form->id), 'title' => Value::text($form->title)];
            }
        }

        return $out;
    }

    public function element(string $element): array
    {
        if ($this->elements === []) {
            foreach ((new FormService())->components(0) as $group) {
                foreach (Value::maps($group) as $component) {
                    $this->elements[Value::text($component['element'] ?? '')] ??= $component;
                }
            }
        }

        return $this->elements[$element] ?? throw new \RuntimeException("bfforms: this Fluent Forms has no field type {$element}");
    }

    public function create(string $owner): int
    {
        if (!$this->canCreate()) {
            throw new \RuntimeException('bfforms: you are not allowed to create Fluent Forms forms');
        }
        $form = (new FormService())->store(['predefined' => 'blank_form', 'type' => 'form']);
        $id = Value::int($form->id);
        if ($id <= 0) {
            throw new \RuntimeException('bfforms: Fluent Forms could not create the form');
        }
        Helper::setFormMeta($id, self::OWNER_META, $owner);

        return $id;
    }

    public function update(int $formId, string $title, array $data): void
    {
        if (!$this->canEdit($formId)) {
            throw new \RuntimeException('bfforms: you are not allowed to edit Fluent Forms forms');
        }
        (new FormService())->update(['form_id' => $formId, 'title' => $title, 'formFields' => (string) wp_json_encode($data)]);
    }

    public function claim(int $formId, string $owner): void
    {
        if (!$this->canEdit($formId)) {
            throw new \RuntimeException('bfforms: you are not allowed to edit Fluent Forms forms');
        }
        Helper::setFormMeta($formId, self::OWNER_META, $owner);
    }

    public function mails(int $formId): bool
    {
        foreach (FormMeta::where('form_id', $formId)->where('meta_key', 'notifications')->get() as $row) {
            if (FluentForm::yes(Value::map(json_decode(Value::text($row->value), true))['enabled'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    public function canCreate(): bool
    {
        return Acl::hasPermission(self::PERMISSION);
    }

    public function canEdit(int $formId): bool
    {
        return Acl::hasPermission(self::PERMISSION, $formId);
    }
}
