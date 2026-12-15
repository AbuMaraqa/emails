import { t } from './i18n';

/** What the server accepts for one file field (UploadLimits::from on the FormRequest's rules). */
export interface FileLimits {
    max_kb: number | null;
    types: string[];
    extensions: string[];
}

function size(kilobytes: number): string {
    return kilobytes < 1024 ? t(':size KB', { size: kilobytes }) : t(':size MB', { size: Math.round((kilobytes / 1024) * 10) / 10 });
}

/** Why the server would refuse this file, known before sending it; null when it looks right. */
export function fileProblem(file: File, limits?: FileLimits): string | null {
    if (!limits) return null;

    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';
    const accepted = limits.types.length ? limits.types.includes(file.type) : !limits.extensions.length || limits.extensions.includes(extension);

    if (!accepted) return t('This kind of file is not accepted. Choose one of: :types.', { types: limits.extensions.join(', ') });
    if (limits.max_kb !== null && file.size > limits.max_kb * 1024) return t('This file is too large. The largest size is :size.', { size: size(limits.max_kb) });

    return null;
}
