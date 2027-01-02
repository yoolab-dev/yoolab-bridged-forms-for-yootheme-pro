/*
 * Builder fields for the Bridged Form element. Loaded as a module after YOOtheme's own
 * customizer script, which exposes the field registry (window.$fields) and the HTTP client
 * (window.yootheme.http, which adds the route and the CSRF header).
 *
 * Vue 2.7 runtime only (no template compiler), hence render functions.
 */

const registry = window.$fields;
const { http } = window.yootheme ?? {};

if (!registry || !http) {
    console.warn('[bfforms] YOOtheme customizer API not found; builder fields not registered.');
} else {
    // Every built-in field extends the same base (value getter/setter, label, attrs).
    const Base = registry.FieldText?.extends;

    /**
     * Props copied from the plugin schema onto each bfforms_field item ("binding").
     *
     * @param {SchemaField} field
     */
    function bindingProps(field) {
        return {
            field_id: field.id,
            field_type: field.type,
            field_label: field.label,
            field_required: field.required,
            field_multiple: field.multiple,
            field_choices: field.choices,
            field_placeholder: field.placeholder,
            field_default: field.default,
            field_minlength: field.minLength,
            field_maxlength: field.maxLength,
            field_min: field.min,
            field_max: field.max,
            field_unsupported: field.unsupportedReason,
            field_accept: field.accept ?? [],
            field_maxbytes: field.maxBytes ?? null,
            field_maxfiles: field.maxFiles ?? null,
        };
    }

    /**
     * New children for the element: plugin field order, existing layout props kept per
     * field id, fields deleted in the plugin dropped. A label the user edited survives; a
     * label still equal to the old plugin label follows the plugin.
     *
     * @param {CustomizerBuilder} Builder
     * @param {BuilderNode} node
     * @param {FormSchema} schema
     */
    function syncChildren(Builder, node, schema) {
        const existing = new Map((node.children ?? []).map((child) => [child.props?.field_id, child]));

        return schema.fields.map((field) => {
            const old = existing.get(field.id);
            const next = Builder.make('bfforms_field');
            const keepLabel = old && old.props.label !== '' && old.props.label !== old.props.field_label;

            next.props = {
                ...next.props,
                ...(old?.props ?? {}),
                ...bindingProps(field),
                label: keepLabel ? old.props.label : field.label,
            };

            return next;
        });
    }

    function newKey() {
        const bytes = crypto.getRandomValues(new Uint8Array(8));
        return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    }

    /** @param {any} error an exception or the HTTP client's failed answer */
    function errorMessage(error) {
        return error?.json?.message ?? error?.message ?? String(error);
    }

    /**
     * Why a field is not rendered. The layout keeps it in English, as the plugin's adapter says it.
     *
     * @param {CustomizerField} field
     * @param {string} reason
     */
    function unsupportedReason(field, reason) {
        const [, plugin, type] = /^The (.+) field type "(.*)" is not supported\.$/.exec(reason) ?? [];

        return plugin ? field.$t('The %plugin% field type "%type%" is not supported.', { plugin, type }) : field.$t(reason);
    }

    registry.FieldBfformsSource = {
        extends: Base,
        inject: ['Builder', '$node'],
        data: () => ({ providers: [], loading: true, syncing: false, error: '', notice: '' }),
        computed: {
            binding() {
                return this.value ?? {};
            },
            forms() {
                return this.providers.find((p) => p.id === this.binding.provider)?.forms ?? [];
            },
        },
        mounted() {
            http('bfforms/forms')
                .post({})
                .json((/** @type {{ providers: FormProvider[] }} */ { providers }) => {
                    this.providers = providers;
                    if (!this.binding.provider && providers.length) {
                        this.update({ provider: providers[0].id });
                    }
                })
                .catch((e) => (this.error = errorMessage(e)))
                .finally(() => (this.loading = false));
        },
        methods: {
            update(patch) {
                this.value = { ...this.binding, ...patch };
            },
            select(key, value) {
                // A different form invalidates the synced hash; the key stays (one element = one key).
                this.update(key === 'provider' ? { provider: value, id: '', hash: '', title: '' } : { id: value, hash: '' });
                this.notice = '';
            },
            sync() {
                const { provider, id } = this.binding;
                if (!provider || !id) return;

                this.syncing = true;
                this.error = this.notice = '';

                http('bfforms/schema')
                    .post({ provider, form: id })
                    .json((/** @type {FormSchema} */ schema) => {
                        this.Builder.replaceChildren(this.$node, syncChildren(this.Builder, this.$node, schema));
                        this.update({ hash: schema.hash, title: schema.title, key: this.binding.key || newKey() });

                        const unsupported = schema.fields.filter((f) => f.type === 'unsupported');
                        this.notice = unsupported.length
                            ? this.$t('Not rendered by the bridge: %fields%. Use Embed mode or change these fields.', {
                                  fields: unsupported.map((f) => f.label || f.id).join(', '),
                              })
                            : schema.fields.length === 1
                              ? this.$t('1 field synced.')
                              : this.$t('%count% fields synced.', { count: schema.fields.length });
                        if (schema.captcha === 'recaptcha') {
                            this.notice += ' ' + this.$t('This form uses reCAPTCHA, which the bridge cannot pass through yet: use Embed mode or switch the plugin to Turnstile.');
                        }
                    })
                    .catch((e) => (this.error = errorMessage(e)))
                    .finally(() => (this.syncing = false));
            },
        },
        render(h) {
            /**
             * @param {'provider' | 'id'} key
             * @param {FormOption[]} options
             * @param {string} placeholder
             */
            const select = (key, options, placeholder) =>
                h(
                    'select',
                    {
                        class: 'uk-select uk-margin-small-bottom',
                        domProps: { value: this.binding[key] ?? '' },
                        on: { change: (/** @type {{ target: HTMLSelectElement }} */ e) => this.select(key, e.target.value) },
                    },
                    [
                        h('option', { domProps: { value: '' } }, placeholder),
                        ...options.map((o) => h('option', { key: o.id, domProps: { value: o.id } }, o.title)),
                    ],
                );

            const children = [];

            if (this.loading) {
                children.push(h('div', { attrs: { 'uk-spinner': 'ratio: 0.6' } }));
            } else if (!this.providers.length && !this.error) {
                children.push(
                    h('p', { class: 'uk-text-danger uk-margin-small' }, this.$t('No supported form plugin is active (e.g. Contact Form 7).')),
                );
            } else {
                children.push(select('provider', this.providers, this.$t('- Select plugin -')));
                children.push(select('id', this.forms, this.$t('- Select form -')));
                children.push(
                    h(
                        'button',
                        {
                            class: 'uk-button uk-button-default uk-width-1-1',
                            attrs: { type: 'button', disabled: !this.binding.id || this.syncing },
                            on: { click: this.sync },
                        },
                        this.syncing ? this.$t('Syncing…') : this.$t('Sync fields'),
                    ),
                );
            }

            if (this.error) children.push(h('p', { class: 'uk-text-danger uk-margin-small' }, this.error));
            if (this.notice) children.push(h('p', { class: 'uk-text-muted uk-margin-small' }, this.notice));

            return h('div', children);
        },
    };

    /** Read-only summary of an item's binding; edits belong in the form plugin. */
    registry.FieldBfformsBinding = {
        extends: Base,
        render(h) {
            const v = this.values ?? {};
            const rows = [
                [this.$t('Field'), v.field_id],
                [this.$t('Type'), v.field_type],
                [this.$t('Required'), v.field_required ? this.$t('Yes') : this.$t('No')],
            ];
            const notice = v.field_unsupported
                ? [h('p', { class: 'uk-text-danger uk-margin-small' }, `${this.$t('Not rendered')}: ${unsupportedReason(this, v.field_unsupported)}`)]
                : [];

            return h('div', [
                h(
                    'dl',
                    { class: 'uk-description-list uk-margin-remove' },
                    rows.flatMap(([k, val]) => [h('dt', k), h('dd', { class: 'uk-text-break' }, val || '—')]),
                ),
                ...notice,
            ]);
        },
    };
}

/*
 * Joomla: a design is a builder module, and the customizer can only be sent to its Modules list
 * (`section`). Open the design named by the previewed address, once the list shows it. YOOtheme
 * titles each entry "<type> (<id>)".
 */
const site = new URLSearchParams(window.location.search).get('site') ?? '';
const design = /[?&]bfforms_design=(\d+)/.exec(site)?.[1];

if (design) {
    const open = () => {
        /** @type {HTMLElement | null} */
        const link = document.querySelector(`a[title$="(${design})"]`);
        link?.click();

        return Boolean(link);
    };

    if (!open()) {
        const observer = new MutationObserver(() => open() && observer.disconnect());
        observer.observe(document.body, { childList: true, subtree: true });
        // Another YOOtheme version may render the list differently: leave the user there.
        setTimeout(() => observer.disconnect(), 15000);
    }
}
