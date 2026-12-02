import { formatArs, formatDate, formatNum, parseDecimal } from './format';

describe('format (es-AR)', () => {
  it('formatea moneda argentina', () => {
    expect(formatArs('1234567.89')).toBe('$ 1.234.567,89');
    expect(formatArs(0)).toBe('$ 0,00');
    expect(formatArs(null)).toBe('—');
  });

  it('formatea números con coma decimal y sin ceros de más', () => {
    expect(formatNum('162.5000')).toBe('162,5');
    expect(formatNum('2.6', 4)).toBe('2,6');
    expect(formatNum('1234.5')).toBe('1.234,5');
  });

  it('acepta decimales con coma o con punto', () => {
    expect(parseDecimal('2,60')).toBe(2.6);
    expect(parseDecimal('2.60')).toBe(2.6);
    expect(parseDecimal('1.234,5')).toBe(1234.5);
    expect(parseDecimal(' 40 ')).toBe(40);
    expect(parseDecimal('abc')).toBeNull();
    expect(parseDecimal('')).toBeNull();
  });

  it('formatea fechas dd/mm/aaaa', () => {
    expect(formatDate('2026-12-08')).toBe('08/12/2026');
  });
});
