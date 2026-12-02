import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatMenuModule } from '@angular/material/menu';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatDialog } from '@angular/material/dialog';
import { Observable } from 'rxjs';
import { QuotesService } from '../../core/quotes.service';
import { CustomersService } from '../../core/customers.service';
import { NotifyService } from '../../core/notify.service';
import { Assumption, Customer, ParamDef, Quote, QuoteItem, QuoteLine, QuoteStatus } from '../../core/models';
import { ArsPipe, DatePipeAr, NumPipe, StatusLabelPipe, formatNum, parseDecimal } from '../../core/format';
import { ParamInputsComponent, ParamValues } from '../../shared/param-inputs.component';
import { FormDialogComponent, FormField } from '../../shared/form-dialog.component';
import { ConfirmDialogComponent } from '../../shared/confirm-dialog.component';
import { AddItemDialogComponent } from './add-item-dialog.component';
import { CustomerDialogComponent } from '../customers/customer-dialog.component';
import { downloadBlob, today } from '../../core/prices.service';

@Component({
  selector: 'app-quote-editor',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatTooltipModule, MatExpansionModule, MatMenuModule, MatProgressBarModule, MatButtonToggleModule, MatSlideToggleModule, ArsPipe, NumPipe, DatePipeAr, StatusLabelPipe, ParamInputsComponent],
  templateUrl: './quote-editor.component.html',
  styleUrl: './quote-editor.component.scss',
})
export class QuoteEditorComponent implements OnInit {
  id = input.required<string>();
  private service = inject(QuotesService);
  private customersService = inject(CustomersService);
  private notify = inject(NotifyService);
  private dialog = inject(MatDialog);
  private router = inject(Router);

  quote = signal<Quote | null>(null);
  customers = signal<Customer[]>([]);
  busy = signal(false);
  header = { title: '', customer_id: null as number | null, price_date: '', valid_until: '', margin: '', iva: '', technical_notes: '', pdf_detail_level: 'summary' as 'summary' | 'detailed' };
  noteText = '';

  editable = computed(() => this.quote()?.status === 'draft');
  pendingAssumptions = computed(() => this.quote()?.assumptions.filter((a) => a.status === 'suggested').length ?? 0);
  openUnrecognized = computed(() => this.quote()?.unrecognized.filter((u) => !u.resolved) ?? []);
  openQuestions = computed(() => this.quote()?.questions.filter((u) => !u.resolved) ?? []);
  missingPrices = computed(() => this.quote()?.alerts.filter((a) => a.type === 'missing_price') ?? []);
  staleAlerts = computed(() => this.quote()?.alerts.filter((a) => a.type === 'stale_price') ?? []);

  ngOnInit(): void {
    this.customersService.list({ per_page: 100 }).subscribe((r) => this.customers.set(r.data));
    this.load();
  }

  load(): void {
    this.service.get(+this.id()).subscribe({ next: (q) => this.set(q), error: (e) => this.notify.error(e) });
  }

  set(q: Quote): void {
    this.quote.set(q);
    this.header = {
      title: q.title ?? '', customer_id: q.customer_id, price_date: q.price_date, valid_until: q.valid_until ?? '',
      margin: formatNum(q.margin_pct), iva: formatNum(q.iva_pct), technical_notes: q.technical_notes ?? '', pdf_detail_level: q.pdf_detail_level,
    };
    this.busy.set(false);
  }

  /** Ejecuta una acción que devuelve el presupuesto completo. */
  run(obs: Observable<Quote>, ok?: string): void {
    this.busy.set(true);
    obs.subscribe({
      next: (q) => { this.set(q); if (ok) this.notify.ok(ok); },
      error: (e) => { this.busy.set(false); this.notify.error(e); },
    });
  }

  saveHeader(): void {
    const q = this.quote();
    if (!q || !this.editable()) return;
    const margin = parseDecimal(this.header.margin);
    const iva = parseDecimal(this.header.iva);
    if (margin === null || iva === null) { this.notify.error(null, 'Margen e IVA deben ser números.'); return; }
    this.run(this.service.update(q.id, {
      title: this.header.title || null, customer_id: this.header.customer_id, price_date: this.header.price_date, valid_until: this.header.valid_until || null,
      margin_pct: String(margin), iva_pct: String(iva), technical_notes: this.header.technical_notes || null, pdf_detail_level: this.header.pdf_detail_level,
    }), 'Presupuesto actualizado.');
  }

  newCustomer(): void {
    this.dialog.open(CustomerDialogComponent, { data: null, width: '560px' }).afterClosed().subscribe((c?: Customer) => {
      if (!c) return;
      this.customers.set([...this.customers(), c]);
      this.header.customer_id = c.id;
      this.saveHeader();
    });
  }

  recalculate(): void { this.run(this.service.recalculate(this.quote()!.id), 'Presupuesto recalculado.'); }
  updateToTodayPrices(): void { this.run(this.service.recalculate(this.quote()!.id, today()), 'Actualizado a precios de hoy.'); }

  addItem(): void {
    this.dialog.open(AddItemDialogComponent, { data: { quoteId: this.quote()!.id } }).afterClosed().subscribe((q?: Quote) => {
      if (q) { this.set(q); this.notify.ok('Partida agregada.'); }
    });
  }

  updateParams(item: QuoteItem, values: ParamValues): void {
    const changed = Object.entries(values).some(([k, v]) => String(v ?? '') !== String(item.parameters?.[k] ?? ''));
    if (!changed) return;
    this.run(this.service.updateItem(this.quote()!.id, item.id, { parameters: values }));
  }

  deleteItem(item: QuoteItem): void {
    this.confirm('Quitar partida', `¿Quitar "${item.description}" del presupuesto?`, () => this.run(this.service.deleteItem(this.quote()!.id, item.id), 'Partida quitada.'));
  }

  addOtherLine(item: QuoteItem): void {
    this.form('Agregar línea manual', [
      { key: 'description', label: 'Descripción', type: 'text', required: true, hint: 'Ej.: flete, volquete, viáticos' },
      { key: 'quantity', label: 'Cantidad', type: 'number', required: true },
      { key: 'unit', label: 'Unidad', type: 'text' },
      { key: 'unit_price', label: 'Precio unitario', type: 'number', required: true },
    ], { quantity: 1, unit: 'u' }, (v) => this.service.addLine(this.quote()!.id, item.id, v as { description: string; quantity: number; unit_price: number }));
  }

  editLine(line: QuoteLine): void {
    const fields: FormField[] = [];
    if (line.kind === 'other') fields.push({ key: 'description', label: 'Descripción', type: 'text', required: true });
    if (line.kind === 'material') fields.push({ key: 'packs', label: `Cantidad de ${line.pack_label ?? 'presentaciones'}`, type: 'number', required: true });
    else fields.push({ key: 'quantity', label: `Cantidad (${line.unit})`, type: 'number', required: true });
    fields.push({ key: 'unit_price', label: line.kind === 'material' ? 'Precio por presentación' : 'Precio unitario', type: 'number', required: true });
    if (line.kind !== 'other') fields.push({ key: 'override_reason', label: 'Motivo del cambio', type: 'textarea', required: true });
    this.form(line.kind === 'other' ? 'Editar línea' : 'Editar línea a mano', fields, {
      description: line.description, packs: line.packs, quantity: line.quantity, unit_price: line.unit_price, override_reason: line.override_reason ?? '',
    }, (v) => this.service.overrideLine(line.id, v));
  }

  revertLine(line: QuoteLine): void {
    if (line.kind === 'other') {
      this.confirm('Eliminar línea', `¿Eliminar "${line.description}"?`, () => this.run(this.service.revertLine(line.id), 'Línea eliminada.'));
    } else {
      this.run(this.service.revertLine(line.id), 'Se volvió al valor calculado.');
    }
  }

  // Supuestos, no reconocidos y preguntas
  confirmAssumption(a: Assumption): void { this.run(this.service.updateAssumption(a.id, { status: 'confirmed' })); }
  correctAssumption(a: Assumption): void {
    const def = this.paramDef(a);
    const fields: FormField[] = a.parameter && def
      ? [def.type === 'boolean'
        ? { key: 'value', label: def.label, type: 'bool' }
        : def.type === 'select'
          ? { key: 'value', label: def.label, type: 'select', options: (def.options ?? []).map((o) => ({ value: String(o.value), label: o.label })) }
          : { key: 'value', label: `${def.label}${def.unit ? ' (' + def.unit + ')' : ''}`, type: 'number', required: true }]
      : [{ key: 'text', label: 'Texto del supuesto', type: 'textarea', required: true }];
    this.form('Corregir supuesto', fields, { value: def?.type === 'boolean' ? a.value === 'true' || a.value === '1' : a.value, text: a.text },
      (v) => this.service.updateAssumption(a.id, { status: 'corrected', ...v }));
  }
  toggleAssumptionPdf(a: Assumption): void { this.run(this.service.updateAssumption(a.id, { show_in_pdf: !a.show_in_pdf })); }
  resolveUnrecognized(id: number): void { this.run(this.service.resolveUnrecognized(id)); }
  resolveQuestion(id: number): void { this.run(this.service.resolveQuestion(id)); }

  paramDef(a: Assumption): ParamDef | undefined {
    const item = this.quote()?.items.find((i) => i.id === a.quote_item_id);
    return item?.work_item?.parameters?.find((p) => p.name === a.parameter);
  }

  // Ciclo comercial
  downloadPdf(): void {
    const q = this.quote()!;
    this.busy.set(true);
    this.service.downloadPdf(q.id).subscribe({
      next: (b) => { downloadBlob(b, `${q.number}-v${q.version}.pdf`); this.busy.set(false); },
      error: (e) => { this.busy.set(false); this.notify.error(e, 'No se pudo generar el PDF.'); },
    });
  }

  viewSourcePdf(): void {
    const q = this.quote()!;
    this.service.sourcePdf(q.id).subscribe({ next: (b) => downloadBlob(b, `pedido-${q.number}.pdf`), error: (e) => this.notify.error(e) });
  }

  send(): void {
    const q = this.quote()!;
    this.form('Enviar presupuesto por email', [
      { key: 'email', label: 'Email del cliente', type: 'text', required: true },
      { key: 'message', label: 'Mensaje (opcional)', type: 'textarea' },
    ], { email: q.customer?.email ?? '', message: '' }, (v) => this.service.send(q.id, v as { email: string; message?: string }), 'Presupuesto enviado.');
  }

  setStatus(status: QuoteStatus): void {
    const label = status === 'accepted' ? 'aceptado' : 'rechazado';
    this.dialog.open(ConfirmDialogComponent, { data: { title: `Marcar como ${label}`, inputLabel: 'Nota (opcional)', confirm: 'Confirmar' } })
      .afterClosed().subscribe((note?: string) => {
        if (note === undefined) return;
        this.run(this.service.setStatus(this.quote()!.id, status, note || undefined), `Presupuesto ${label}.`);
      });
  }

  newVersion(): void {
    this.confirm('Nueva versión', 'Se crea una copia en borrador con el mismo número y versión siguiente.', () => {
      this.service.newVersion(this.quote()!.id).subscribe({ next: (q) => { this.notify.ok(`Versión ${q.version} creada.`); this.router.navigate(['/quotes', q.id]); }, error: (e) => this.notify.error(e) });
    });
  }

  duplicate(): void {
    this.service.duplicate(this.quote()!.id).subscribe({ next: (q) => { this.notify.ok(`Copia creada: ${q.number}.`); this.router.navigate(['/quotes', q.id]); }, error: (e) => this.notify.error(e) });
  }

  deleteQuote(): void {
    this.confirm('Eliminar borrador', 'Se elimina el presupuesto en borrador. Esta acción no se puede deshacer.', () => {
      this.service.remove(this.quote()!.id).subscribe({ next: () => { this.notify.ok('Borrador eliminado.'); this.router.navigate(['/quotes']); }, error: (e) => this.notify.error(e) });
    });
  }

  addNote(): void {
    if (!this.noteText.trim()) return;
    this.run(this.service.addNote(this.quote()!.id, this.noteText.trim()), 'Nota agregada.');
    this.noteText = '';
  }

  goToVersion(id: number): void { this.router.navigate(['/quotes', id]); }

  lineAlert(line: QuoteLine): string {
    if (line.price_missing && !line.is_override) return 'Sin precio cargado';
    if (line.price_is_stale && !line.is_override) return 'Precio desactualizado';
    return '';
  }

  statusEventLabel(s: string | null): string {
    return s ? ({ draft: 'Borrador', sent: 'Enviado', accepted: 'Aceptado', rejected: 'Rechazado', expired: 'Vencido' } as Record<string, string>)[s] ?? s : '—';
  }

  private confirm(title: string, message: string, then: () => void): void {
    this.dialog.open(ConfirmDialogComponent, { data: { title, message, confirm: 'Aceptar' } }).afterClosed().subscribe((ok) => ok && then());
  }

  private form(title: string, fields: FormField[], value: Record<string, unknown>, save: (v: Record<string, unknown>) => Observable<Quote>, ok = 'Guardado.'): void {
    this.dialog.open(FormDialogComponent, { width: '520px', data: { title, fields, value, save } }).afterClosed().subscribe((q?: Quote) => {
      if (q && typeof q === 'object') { this.set(q); this.notify.ok(ok); }
    });
  }
}
