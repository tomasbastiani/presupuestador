import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatCardModule } from '@angular/material/card';
import { MatTableModule } from '@angular/material/table';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatTabsModule } from '@angular/material/tabs';
import { MatTooltipModule } from '@angular/material/tooltip';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatDialog } from '@angular/material/dialog';
import { ActivatedRoute } from '@angular/router';
import { CatalogService } from '../../core/catalog.service';
import { BulkAdjustResult, PricesService, downloadBlob, today } from '../../core/prices.service';
import { NotifyService } from '../../core/notify.service';
import { PriceImport, PriceRow, Trade } from '../../core/models';
import { ArsPipe, DatePipeAr, parseDecimal } from '../../core/format';
import { ExampleBannerComponent } from '../../shared/example-banner.component';
import { FormDialogComponent } from '../../shared/form-dialog.component';
import { ConfirmDialogComponent } from '../../shared/confirm-dialog.component';

const SOURCE_LABELS: Record<string, string> = { seed_example: 'Ejemplo', manual: 'Manual', import: 'Importación', bulk_adjust: 'Ajuste masivo' };

@Component({
  selector: 'app-prices',
  standalone: true,
  imports: [FormsModule, MatCardModule, MatTableModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule, MatTabsModule, MatTooltipModule, MatProgressBarModule, ArsPipe, DatePipeAr, ExampleBannerComponent],
  templateUrl: './prices.component.html',
  styles: [`.filter { width: 200px; } .stale { color: #b45309; font-weight: 500; } .missing { color: #c62828; }
    .history { background: #faf6f1; padding: 6px 12px; font-size: 13px; } .history div { padding: 2px 0; }
    code { font-size: 12px; background: #f3efe9; padding: 1px 5px; border-radius: 4px; }
    .preview-table { max-height: 320px; overflow: auto; } .err-row { color: #c62828; font-size: 13px; }
    tr.expanded-row { height: 0; } .clickable { cursor: pointer; }`],
})
export class PricesComponent implements OnInit {
  private prices = inject(PricesService);
  private catalog = inject(CatalogService);
  private notify = inject(NotifyService);
  private dialog = inject(MatDialog);
  private route = inject(ActivatedRoute);

  rows = signal<PriceRow[]>([]);
  trades = signal<Trade[]>([]);
  examplePrices = signal(false);
  staleDays = signal(30);
  loading = signal(false);
  expanded = signal<string | null>(null);
  filters = { type: '', trade_id: null as number | null, stale: false };
  cols = ['code', 'name', 'trade', 'current', 'valid_from', 'source', 'actions'];
  sourceLabel = (s: string) => SOURCE_LABELS[s] ?? s;

  // Ajuste masivo
  bulk = { percent: '', trade_id: null as number | null, priceable_type: '' as string, valid_from: today() };
  bulkPreview = signal<BulkAdjustResult | null>(null);

  // Importación
  importValidFrom = today();
  importFile: File | null = null;
  currentImport = signal<PriceImport | null>(null);
  imports = signal<PriceImport[]>([]);

  ngOnInit(): void {
    if (this.route.snapshot.queryParamMap.get('stale')) this.filters.stale = true;
    this.catalog.trades().subscribe((t) => this.trades.set(t.data));
    this.load();
    this.loadImports();
  }

  load(): void {
    this.loading.set(true);
    this.prices.list({ type: this.filters.type, trade_id: this.filters.trade_id ?? undefined, stale: this.filters.stale }).subscribe({
      next: (r) => { this.rows.set(r.data); this.examplePrices.set(r.example_prices); this.staleDays.set(r.stale_price_days); this.loading.set(false); },
      error: (e) => { this.notify.error(e); this.loading.set(false); },
    });
  }

  loadImports(): void { this.prices.imports().subscribe((r) => this.imports.set(r.data)); }

  key(r: PriceRow): string { return `${r.priceable_type}:${r.priceable_id}`; }
  toggle(r: PriceRow): void { this.expanded.set(this.expanded() === this.key(r) ? null : this.key(r)); }
  isExpanded = (_: number, r: PriceRow) => this.expanded() === this.key(r);

  newPrice(r: PriceRow): void {
    this.dialog.open(FormDialogComponent, {
      width: '480px',
      data: {
        title: `Nuevo precio: ${r.name}`,
        fields: [
          { key: 'price', label: r.priceable_type === 'material' ? `Precio por ${r.pack_label ?? r.unit}` : `Precio por ${r.unit}`, type: 'number', required: true },
          { key: 'valid_from', label: 'Vigente desde', type: 'date', required: true },
        ],
        value: { price: r.current?.price ?? '', valid_from: today() },
        save: (v: Record<string, unknown>) => this.prices.create({ priceable_type: r.priceable_type, priceable_id: r.priceable_id, price: v['price'] as number, valid_from: v['valid_from'] as string }),
      },
    }).afterClosed().subscribe((ok) => { if (ok) { this.notify.ok('Precio cargado.'); this.load(); } });
  }

  previewBulk(): void {
    const percent = parseDecimal(this.bulk.percent);
    if (percent === null) { this.notify.error(null, 'Ingresá un porcentaje válido.'); return; }
    this.prices.bulkAdjust({ percent, trade_id: this.bulk.trade_id, priceable_type: this.bulk.priceable_type || null, valid_from: this.bulk.valid_from, preview: true }).subscribe({
      next: (r) => this.bulkPreview.set(r),
      error: (e) => this.notify.error(e),
    });
  }

  applyBulk(): void {
    const percent = parseDecimal(this.bulk.percent);
    if (percent === null) return;
    this.dialog.open(ConfirmDialogComponent, { data: { title: 'Aplicar ajuste masivo', message: `Se crearán ${this.bulkPreview()?.count ?? 0} precios nuevos con ${this.bulk.percent} % de ajuste, vigentes desde ${this.bulk.valid_from}. Los precios anteriores quedan en el historial.`, confirm: 'Aplicar' } })
      .afterClosed().subscribe((ok) => {
        if (!ok) return;
        this.prices.bulkAdjust({ percent, trade_id: this.bulk.trade_id, priceable_type: this.bulk.priceable_type || null, valid_from: this.bulk.valid_from, preview: false }).subscribe({
          next: (r) => { this.notify.ok(`Se ajustaron ${r.count} precios.`); this.bulkPreview.set(null); this.bulk.percent = ''; this.load(); },
          error: (e) => this.notify.error(e),
        });
      });
  }

  onFile(ev: Event): void {
    const input = ev.target as HTMLInputElement;
    this.importFile = input.files?.[0] ?? null;
  }

  downloadTemplate(): void {
    this.prices.template().subscribe((b) => downloadBlob(b, 'plantilla-precios.csv'));
  }

  upload(): void {
    if (!this.importFile) return;
    this.prices.upload(this.importFile, this.importValidFrom).subscribe({
      next: (r) => { this.currentImport.set(r); this.loadImports(); },
      error: (e) => this.notify.error(e),
    });
  }

  applyImport(imp: PriceImport): void {
    this.prices.apply(imp.id).subscribe({
      next: (r) => { this.currentImport.set(r); this.notify.ok(`Se aplicaron ${r.rows_ok} precios.`); this.load(); this.loadImports(); },
      error: (e) => this.notify.error(e),
    });
  }

  rollbackImport(imp: PriceImport): void {
    this.dialog.open(ConfirmDialogComponent, { data: { title: 'Revertir importación', message: 'Se borran los precios creados por esta importación y vuelven a regir los anteriores.', confirm: 'Revertir', danger: true } })
      .afterClosed().subscribe((ok) => {
        if (!ok) return;
        this.prices.rollback(imp.id).subscribe({
          next: (r) => { if (this.currentImport()?.id === r.id) this.currentImport.set(r); this.notify.ok('Importación revertida.'); this.load(); this.loadImports(); },
          error: (e) => this.notify.error(e),
        });
      });
  }

  statusLabel(s: string): string { return { preview: 'Vista previa', applied: 'Aplicada', rolled_back: 'Revertida', failed: 'Fallida' }[s] ?? s; }
}
