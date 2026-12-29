// Types for the scripts in modules/bfforms/assets/js (development only, not shipped).

/** The part of Cloudflare Turnstile's browser API that bfforms.js uses. */
interface Turnstile {
    reset(widget?: string | HTMLElement): void;
}

/** Vue 2's createElement, as YOOtheme's customizer hands it to a render function. */
type CreateElement = (tag: string, data?: unknown, children?: unknown) => unknown;

interface HttpRequest {
    post(body: unknown): {
        json<T>(done: (result: T) => void): Promise<void>;
    };
}

interface BuilderNode {
    props: Record<string, unknown>;
    children?: BuilderNode[];
}

interface CustomizerBuilder {
    make(type: string): BuilderNode;
    replaceChildren(node: BuilderNode, children: BuilderNode[]): void;
}

interface SchemaField {
    id: string;
    type: string;
    label: string;
    required: boolean;
    multiple: boolean;
    choices: unknown;
    placeholder: string;
    default: string;
    minLength: number | null;
    maxLength: number | null;
    min: unknown;
    max: unknown;
    unsupportedReason: string;
    accept?: string[];
    maxBytes?: number | null;
    maxFiles?: number | null;
}

/** Answer of the bfforms/schema route. */
interface FormSchema {
    hash: string;
    title: string;
    captcha: string | null;
    fields: SchemaField[];
}

interface FormOption {
    id: string;
    title: string;
}

/** One entry of the bfforms/forms route's answer. */
interface FormProvider extends FormOption {
    forms: FormOption[];
}

/** What the element stores for its form. */
interface FormBinding {
    provider?: string;
    id?: string;
    hash?: string;
    title?: string;
    key?: string;
}

/** `this` inside a customizer field (Vue 2 instance of YOOtheme's field component). */
interface CustomizerField {
    value: FormBinding | undefined;
    values: Record<string, string | undefined> | undefined;
    Builder: CustomizerBuilder;
    $node: BuilderNode;
    $t(text: string, values?: Record<string, unknown>): string;
    providers: FormProvider[];
    loading: boolean;
    syncing: boolean;
    error: string;
    notice: string;
    readonly binding: FormBinding;
    readonly forms: FormOption[];
    update(patch: FormBinding): void;
    select(key: 'provider' | 'id', value: string): void;
    sync(): void;
}

type FieldComponent = ThisType<CustomizerField> & {
    extends?: unknown;
    inject?: string[];
    data?: () => Partial<CustomizerField>;
    computed?: Record<string, () => unknown> & ThisType<CustomizerField>;
    methods?: Record<string, (...args: any[]) => void> & ThisType<CustomizerField>;
    mounted?(): void;
    render?(h: CreateElement): unknown;
};

interface Window {
    turnstile?: Turnstile;
    $fields?: Record<string, FieldComponent | undefined>;
    yootheme?: { http?: (route: string) => HttpRequest };
}
