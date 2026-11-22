/** Months and years for dropdowns. */
export const months = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

/** This year and the four before it. */
export const years = Array.from({ length: 5 }, (_, i) => new Date().getFullYear() - i);
