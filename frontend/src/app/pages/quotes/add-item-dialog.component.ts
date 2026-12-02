import { Component, OnInit, ViewChild, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { CatalogService } from '../../core/catalog.service';
import { QuotesService } from '../../core/quotes.service';
import { WorkItem } from '../../core/models';
import { ParamInputsComponent } from '../../shared/param-inputs.component';
import { errorMessage } from '../../core/notify.service';
import { parseDecimal } from '../../core/format';

/** Agrega una partida del catálogo (con parámetros) o una partida manual. */
@Component({
  selector: 'app-add-item-dialog',
  standalone: true,
  imports: [FormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonToggleModule, ParamInputsComponent],
  template: `
    <h2 mat-dialog-title>Agregar partida</h2>
    <mat-dialog-content>
      <mat-button-toggle-group [(ngModel)]="mode" class="mb">
        <mat-button-toggle value="catalog">Del catálogo</mat-button-toggle>
        <mat-button-toggle value="manual">Partida manual</mat-button-toggle>
      </mat-button-toggle-group>
      @if (mode === 'catalog') {
        <mat-form-field class="full"><mat-label>Partida tipo</mat-label>
          <mat-select [(ngModel)]="selectedId" (ngModelChange)="select($event)">
            @for (w of workItems(); track w.id) { <mat-option [value]="w.id">{{ w.trade?.name }} — {{ w.name }}</mat-option> }
          </mat-select></mat-form-field>
        @if (selected(); as w) {
          <app-param-inputs #params [defs]="w.parameters" [values]="{}" />
        }
      } @else {
        <mat-form-field class="full"><mat-label>Descripción</mat-label><input matInput [(ngModel)]="manual.description" /></mat-form-field>
        <div class="row">
          <mat-form-field><mat-label>Cantidad</mat-label><input matInput inputmode="decimal" [(ngModel)]="manual.quantity" /></mat-form-field>
          <mat-form-field><mat-label>Unidad</mat-label><input matInput [(ngModel)]="manual.unit" /></mat-form-field>
        </div>
        <p class="muted small">Después agregale líneas con su precio (por ejemplo, flete o volquete).</p>
      }
      @if (error()) { <p class="err">{{ error() }}</p> }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Cancelar</button>
      <button mat-flat-button color="primary" [disabled]="saving() || (mode === 'catalog' ? !selected() : !manual.description.trim())" (click)="save()">Agregar</button>
    </mat-dialog-actions>
  `,
  styles: ['.err { color: #c62828; } mat-dialog-content { min-width: min(560px, 80vw); }'],
})
export class AddItemDialogComponent implements OnInit {
  data = inject<{ quoteId: number }>(MAT_DIALOG_DATA);
  private ref = inject(MatDialogRef<AddItemDialogComponent>);
  private catalog = inject(CatalogService);
  private quotes = inject(QuotesService);
  @ViewChild('params') params?: ParamInputsComponent;

  mode: 'catalog' | 'manual' = 'catalog';
  workItems = signal<WorkItem[]>([]);
  selected = signal<WorkItem | null>(null);
  selectedId: number | null = null;
  manual = { description: '', quantity: '1', unit: 'u' };
  saving = signal(false);
  error = signal('');

  ngOnInit(): void { this.catalog.workItems({ active: true }).subscribe((r) => this.workItems.set(r.data)); }

  select(id: number): void { this.selected.set(this.workItems().find((w) => w.id === id) ?? null); }

  save(): void {
    this.saving.set(true);
    this.error.set('');
    const req = this.mode === 'catalog'
      ? this.quotes.addItem(this.data.quoteId, { work_item_id: this.selected()!.id, parameters: this.params?.current() ?? {} })
      : this.quotes.addItem(this.data.quoteId, { description: this.manual.description, quantity: parseDecimal(this.manual.quantity) ?? 1, unit: this.manual.unit });
    req.subscribe({
      next: (q) => this.ref.close(q),
      error: (e) => { this.error.set(errorMessage(e)); this.saving.set(false); },
    });
  }
}
