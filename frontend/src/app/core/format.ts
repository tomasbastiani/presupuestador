import { Pipe, PipeTransform } from '@angular/core';

const ars = new Intl.NumberFormat('es-AR', { style: 'currency', currency: 'ARS', minimumFractionDigits: 2, maximumFractionDigits: 2 });
const NBSP = new RegExp(String.fromCharCode(160), 'g');

/** "$ 1.234,56" */
export function formatArs(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—';
  const n = typeof value === 'number' ? value : Number(value);
  if (Number.isNaN(n)) return '—';
  return ars.format(n).replace(NBSP, ' ');
}

/** Número con coma decimal, sin ceros de más. */
export function formatNum(value: string | number | null | undefined, maxDecimals = 2): string {
  if (value === null || value === undefined || value === '') return '—';
  const n = typeof value === 'number' ? value : Number(value);
  if (Number.isNaN(n)) return String(value);
  return new Intl.NumberFormat('es-AR', { maximumFractionDigits: maxDecimals }).format(n);
}

/** Acepta "2,60", "2.60" y "1.234,5" y devuelve el número o null. */
export function parseDecimal(input: string | number | null | undefined): number | null {
  if (input === null || input === undefined) return null;
  if (typeof input === 'number') return input;
  let s = input.trim().replace(/\s/g, '');
  if (!s) return null;
  if (s.includes(',') && s.includes('.')) {
    s = s.replace(/\./g, '').replace(',', '.');
  } else if (s.includes(',')) {
    s = s.replace(',', '.');
  }
  const n = Number(s);
  return Number.isFinite(n) ? n : null;
}

export function formatDate(value: string | null | undefined): string {
  if (!value) return '—';
  const d = value.length === 10 ? new Date(value + 'T00:00:00') : new Date(value);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

export const STATUS_LABELS: Record<string, string> = {
  draft: 'Borrador', sent: 'Enviado', accepted: 'Aceptado', rejected: 'Rechazado', expired: 'Vencido',
};

@Pipe({ name: 'ars', standalone: true })
export class ArsPipe implements PipeTransform {
  transform(value: string | number | null | undefined): string { return formatArs(value); }
}

@Pipe({ name: 'num', standalone: true })
export class NumPipe implements PipeTransform {
  transform(value: string | number | null | undefined, decimals = 2): string { return formatNum(value, decimals); }
}

@Pipe({ name: 'fdate', standalone: true })
export class DatePipeAr implements PipeTransform {
  transform(value: string | null | undefined): string { return formatDate(value); }
}

@Pipe({ name: 'statusLabel', standalone: true })
export class StatusLabelPipe implements PipeTransform {
  transform(value: string | null | undefined): string { return value ? (STATUS_LABELS[value] ?? value) : ''; }
}
