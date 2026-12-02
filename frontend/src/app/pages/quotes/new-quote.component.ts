import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatChipsModule } from '@angular/material/chips';
import { MatDialog } from '@angular/material/dialog';
import { QuotesService } from '../../core/quotes.service';
import { CustomersService } from '../../core/customers.service';
import { Customer } from '../../core/models';
import { NotifyService } from '../../core/notify.service';
import { CustomerDialogComponent } from '../customers/customer-dialog.component';

/** Pedidos de ejemplo de la SPEC (§8.4) para la demo. */
export const EXAMPLE_REQUESTS = [
  { label: 'Depto. 3 ambientes', text: 'Pintar departamento de 3 ambientes, 65 m² cubiertos, paredes y cielorrasos, látex interior blanco, 2 manos. Algunas paredes tienen humedad.' },
  { label: 'Tabique con lana', text: 'Tabique de durlock de 4 m de largo por 2,60 de alto, ambas caras, con lana de vidrio.' },
  { label: 'Cielorraso + pintura', text: 'Cielorraso de durlock en living de 5 x 4 y pintarlo con 2 manos.' },
  { label: 'Oficina con enduido', text: 'Pintar paredes de una oficina de 40 m2 con enduido completo.' },
];

@Component({
  selector: 'app-new-quote',
  standalone: true,
  imports: [FormsModule, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatProgressBarModule, MatChipsModule],
  template: `
    <div class="page narrow">
      <div class="page-header"><h1>Nuevo presupuesto desde pedido</h1></div>
      <mat-card>
        @if (step()) { <mat-progress-bar mode="indeterminate" /> }
        <mat-card-content>
          <mat-form-field class="full big">
            <mat-label>Pegá o escribí el pedido del cliente</mat-label>
            <textarea matInput rows="8" [(ngModel)]="text" [disabled]="!!step()"
              placeholder="Ej.: Pintar un departamento de 3 ambientes de 65 m², paredes y cielorrasos, 2 manos…"></textarea>
          </mat-form-field>

          <div class="row">
            <span class="muted small">Ejemplos para probar:</span>
            <mat-chip-set>
              @for (e of examples; track e.label) { <mat-chip (click)="text = e.text" [disabled]="!!step()">{{ e.label }}</mat-chip> }
            </mat-chip-set>
          </div>

          <div class="row mt">
            <button mat-stroked-button (click)="fileInput.click()" [disabled]="!!step()"><mat-icon>upload_file</mat-icon> {{ file ? 'Cambiar PDF' : 'O subí el PDF del pedido' }}</button>
            <input #fileInput type="file" accept="application/pdf" hidden (change)="onFile($event)" />
            @if (file) { <span class="file">{{ file.name }} <button mat-icon-button (click)="file = null" aria-label="Quitar"><mat-icon>close</mat-icon></button></span> }
          </div>

          <div class="row mt">
            <mat-form-field class="customer"><mat-label>Cliente</mat-label>
              <mat-select [(ngModel)]="customerId" [disabled]="!!step()">
                <mat-option [value]="null">Sin cliente por ahora</mat-option>
                @for (c of customers(); track c.id) { <mat-option [value]="c.id">{{ c.name }}</mat-option> }
              </mat-select></mat-form-field>
            <button mat-button (click)="newCustomer()" [disabled]="!!step()"><mat-icon>person_add</mat-icon> Alta rápida</button>
          </div>

          @if (step()) { <p class="step"><mat-icon>hourglass_top</mat-icon> {{ step() }}</p> }

          <div class="row mt">
            <button mat-flat-button color="primary" class="cta" (click)="generate()" [disabled]="!!step() || (!text.trim() && !file)">
              <mat-icon>auto_awesome</mat-icon> Generar presupuesto</button>
            <span class="grow"></span>
            <button mat-button (click)="manual()" [disabled]="!!step()"><mat-icon>edit_note</mat-icon> Armar a mano</button>
          </div>
        </mat-card-content>
      </mat-card>
      <p class="muted small">La IA solo interpreta el pedido (partidas, medidas y supuestos). Cantidades, horas, precios y totales los calcula el sistema con las reglas del catálogo. Revisá los supuestos antes de enviar.</p>
    </div>
  `,
  styles: [`.narrow { max-width: 900px; } .big textarea { font-size: 16px; line-height: 1.5; }
    .customer { width: 320px; } .cta { padding: 0 24px; height: 44px; font-size: 16px; }
    .step { display: flex; align-items: center; gap: 8px; color: #8d4b00; font-weight: 500; }
    .file { display: inline-flex; align-items: center; gap: 4px; background: #f3efe9; border-radius: 16px; padding-left: 12px; }`],
})
export class NewQuoteComponent implements OnInit, OnDestroy {
  private service = inject(QuotesService);
  private customersService = inject(CustomersService);
  private notify = inject(NotifyService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  private dialog = inject(MatDialog);

  examples = EXAMPLE_REQUESTS;
  customers = signal<Customer[]>([]);
  step = signal('');
  text = '';
  file: File | null = null;
  customerId: number | null = null;
  private timer?: ReturnType<typeof setTimeout>;

  ngOnInit(): void {
    const c = this.route.snapshot.queryParamMap.get('customer_id');
    if (c) this.customerId = +c;
    this.customersService.list({ per_page: 100 }).subscribe((r) => this.customers.set(r.data));
  }

  ngOnDestroy(): void { clearTimeout(this.timer); }

  onFile(ev: Event): void {
    const f = (ev.target as HTMLInputElement).files?.[0] ?? null;
    if (f && f.type !== 'application/pdf') { this.notify.error(null, 'El archivo tiene que ser un PDF.'); return; }
    this.file = f;
  }

  newCustomer(): void {
    this.dialog.open(CustomerDialogComponent, { data: null, width: '560px' }).afterClosed().subscribe((c?: Customer) => {
      if (c) { this.customers.set([...this.customers(), c]); this.customerId = c.id; }
    });
  }

  generate(): void {
    this.step.set(this.file ? 'Leyendo el PDF…' : 'Interpretando pedido…');
    this.timer = setTimeout(() => this.step.set('Calculando…'), 1500);
    this.service.interpret({ text: this.text.trim(), file: this.file, customer_id: this.customerId }).subscribe({
      next: (q) => { clearTimeout(this.timer); this.step.set(''); this.router.navigate(['/quotes', q.id]); },
      error: (e) => { clearTimeout(this.timer); this.step.set(''); this.notify.error(e, 'No se pudo interpretar el pedido.'); },
    });
  }

  manual(): void {
    this.service.create({ customer_id: this.customerId }).subscribe({
      next: (q) => this.router.navigate(['/quotes', q.id]),
      error: (e) => this.notify.error(e),
    });
  }
}
