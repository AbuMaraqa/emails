/** What TemplateController sends and takes. */
export interface LocaleInfo {
    code: string;
    native: string;
    dir: 'rtl' | 'ltr';
}

export interface LayoutOption {
    value: string;
    label: string;
    description: string;
}

/** SignatureSettings::normalize() on the server: always every key. */
export interface TemplateSettings {
    /** Null: the company's own colour. */
    primary_color: string | null;
    secondary_color: string | null;
    text_color: string;
    show: Record<string, boolean>;
    photo_shape: string;
    name_size: string;
    slogan: Record<string, string>;
    disclaimer: Record<string, string>;
    secondary_name: boolean;
}

export interface TemplateForm {
    name: string;
    layout: string;
    is_locked: boolean;
    settings: TemplateSettings;
}

/** The add page also says where the template belongs. */
export interface NewTemplateForm extends TemplateForm {
    shared: boolean;
    company_id: number | null;
    assign_to_company: boolean;
}

/** What both form pages are given to offer. */
export interface TemplateFormOptions {
    layouts: LayoutOption[];
    fieldOptions: { value: string; label: string }[];
    shapeOptions: { value: string; label: string }[];
    sizeOptions: { value: string; label: string }[];
    limits: { slogan: number; disclaimer: number };
    locales: LocaleInfo[];
}

export interface TemplateRow {
    id: number;
    name: string;
    layout: string;
    layout_label: string;
    company: string | null;
    is_shared: boolean;
    is_locked: boolean;
    /** TemplateStatus: 0 draft, 1 published, 2 archived. */
    status: number;
    status_label: string;
    version: number | null;
    published_at: string | null;
    has_unpublished_changes: boolean;
}

export interface TemplateDetails extends TemplateRow {
    company_id: number | null;
    settings: TemplateSettings;
    /** What the template was when the page was opened: sent back on save and publish. */
    revision: string;
    is_in_use: boolean;
}

export interface TemplateVersionRow {
    id: number;
    version: number;
    layout: string;
    is_current: boolean;
    published_at: string | null;
    published_by: string | null;
}

/** The company a template is shown and given in, with the colours it has by itself. */
export interface TemplateCompany {
    id: number;
    name: string;
    primary_color: string;
    secondary_color: string;
}

/** Body of PUT templates.assign: every list whole, with the page's `company_id`. */
export interface TemplateAssignments {
    company: boolean;
    departments: number[];
    domains: number[];
    employees: number[];
}

/** Body of POST templates.preview (or templates.preview-new, where `layout` is required). */
export interface PreviewRequest {
    locale: string;
    layout?: string;
    settings?: TemplateSettings;
    company_id?: number | null;
    employee_id?: number | null;
}

export interface PreviewResponse {
    /** For a sandboxed `<iframe srcdoc>` only. */
    html: string;
    /** An example person, not an employee: the page says so. */
    example: boolean;
}
