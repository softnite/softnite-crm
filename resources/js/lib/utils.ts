import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Join CSS classes, later ones win: cn('px-2', isBig && 'px-4'). */
export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}
