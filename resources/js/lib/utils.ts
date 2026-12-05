import type { InertiaLinkProps } from '@inertiajs/vue3';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(href: NonNullable<InertiaLinkProps['href']>) {
    return typeof href === 'string' ? href : href?.url;
}

export function formatUkDate(value: string | number) {
    return typeof value === 'string'
        ? value.replace(/^(\d{4})-(\d{2})-(\d{2})$/, '$3/$2/$1')
        : value;
}
