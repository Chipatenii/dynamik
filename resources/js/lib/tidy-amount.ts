// Keeps digits and one decimal point with up to two decimals (BRAND_UI.md section 5, Forms).
// This only tidies what is typed. The server reads and checks the amount.
export function tidyAmount(value: string): string {
    const [whole = '', ...decimals] = value.replace(/[^\d.]/g, '').split('.');

    return decimals.length === 0 ? whole : `${whole}.${decimals.join('').slice(0, 2)}`;
}
