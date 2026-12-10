const oneDecimal = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 1 });
const noDecimals = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 0 });

/** 4843718 → "4,8 M", 4374000000 → "4.374 M", 917000 → "917 mil". */
export const compact = {
  format(n) {
    const abs = Math.abs(n);
    if (abs >= 100_000_000) return `${noDecimals.format(n / 1_000_000)} M`;
    if (abs >= 1_000_000) return `${oneDecimal.format(n / 1_000_000)} M`;
    if (abs >= 1_000) return `${noDecimals.format(n / 1_000)} mil`;
    return noDecimals.format(n);
  },
};

/** "−USD 4,8 M", "$ 782 M", "EUR 917 mil". */
export function money(value, currency, { signed = false } = {}) {
  const sign = value < 0 ? '−' : signed && value > 0 ? '+' : '';
  const prefix = currency === 'ARS' ? '$' : currency;
  return `${sign}${prefix} ${compact.format(Math.abs(value))}`;
}
