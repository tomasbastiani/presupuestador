import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { MatTableModule } from '@angular/material/table';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatCardModule } from '@angular/material/card';
import { Subject, debounceTime } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { QuoteFilters, QuotesService } from '../../core/quotes.service';
import { CustomersService } from '../../core/customers.service';
import { Customer, QuoteSummary } from '../../core/models';
import { ArsPipe, DatePipeAr, StatusLabelPipe } from '../../core/format';
import { NotifyService } from '../../core/notify.service';

@Component({
  selector: 'app-quotes-list',
  standalone: true,
  imports: [FormsModule, RouterLink, MatTableModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatPaginatorModule, MatProgressBarModule, MatCardModule, ArsPipe, DatePipeAr, StatusLabelPipe],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Presupuestos</h1>
        <a mat-stroked-button routerLink="/quotes/new"><mat-icon>auto_awesome</mat-icon> Nuevo desde pedido</a>
      </div>
      <mat-card>
        <div class="row filters">
          <mat-form-field class="w-search"><mat-label>Buscar (número, título o cliente)</mat-label>
            <input matInput [ngModel]="f.q" (ngModelChange)="search$.next($event)" /><mat-icon matSuffix>search</mat-icon></mat-form-field>
          <mat-form-field class="w-sm"><mat-label>Estado</mat-label>
            <mat-select [(ngModel)]="f.status" (ngModelChange)="reload()">
              <mat-option value="">Todos</mat-option>
              @for (s of statuses; track s.value) { <mat-option [value]="s.value">{{ s.label }}</mat-option> }
            </mat-select></mat-form-field>
          <mat-form-field class="w-sm"><mat-label>Cliente</mat-label>
            <mat-select [(ngModel)]="f.customer_id" (ngModelChange)="reload()">
              <mat-option [value]="null">Todos</mat-option>
              @for (c of customers(); track c.id) { <mat-option [value]="c.id">{{ c.name }}</mat-option> }
            </mat-select></mat-form-field>
          <mat-form-field class="w-date"><mat-label>Desde</mat-label><input matInput type="date" [(ngModel)]="f.from" (change)="reload()" /></mat-form-field>
          <mat-form-field class="w-date"><mat-label>Hasta</mat-label><input matInput type="date" [(ngModel)]="f.to" (change)="reload()" /></mat-form-field>
        </div>
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        @if (!loading() && rows().length === 0) {
          <div class="empty-state"><mat-icon>description</mat-icon><p>No hay presupuestos con estos filtros.</p>
            <a mat-flat-button color="primary" routerLink="/quotes/new">Crear el primero</a></div>
        } @else {
          <div class="table-wrap">
            <table mat-table [dataSource]="rows()">
              <ng-container matColumnDef="number"><th mat-header-cell *matHeaderCellDef>Número</th>
                <td mat-cell *matCellDef="let q"><a [routerLink]="['/quotes', q.id]">{{ q.number }}</a>@if (q.version > 1) { <span class="muted"> v{{ q.version }}</span> }</td></ng-container>
              <ng-container matColumnDef="customer"><th mat-header-cell *matHeaderCellDef>Cliente</th><td mat-cell *matCellDef="let q">{{ q.customer?.name || '—' }}</td></ng-container>
              <ng-container matColumnDef="title"><th mat-header-cell *matHeaderCellDef>Título</th><td mat-cell *matCellDef="let q">{{ q.title || '—' }}</td></ng-container>
              <ng-container matColumnDef="total"><th mat-header-cell *matHeaderCellDef class="num">Total</th><td mat-cell *matCellDef="let q" class="num">{{ q.total | ars }}</td></ng-container>
              <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th>
                <td mat-cell *matCellDef="let q"><span class="chip status-{{ q.status }}">{{ q.status | statusLabel }}</span></td></ng-container>
              <ng-container matColumnDef="date"><th mat-header-cell *matHeaderCellDef>Fecha</th><td mat-cell *matCellDef="let q">{{ q.created_at | fdate }}</td></ng-container>
              <ng-container matColumnDef="valid"><th mat-header-cell *matHeaderCellDef>Validez</th>
                <td mat-cell *matCellDef="let q" [class.expired]="isExpired(q)">{{ q.valid_until | fdate }}@if (isExpired(q)) { <span> (vencido)</span> }</td></ng-container>
              <tr mat-header-row *matHeaderRowDef="cols"></tr>
              <tr mat-row *matRowDef="let row; columns: cols" class="clickable" (click)="open(row)"></tr>
            </table>
          </div>
          <mat-paginator [length]="total()" [pageSize]="20" [pageIndex]="page - 1" [hidePageSize]="true" (page)="onPage($event)" />
        }
      </mat-card>
    </div>
  `,
  styles: [`.filters { padding: 12px 12px 0; } .w-search { width: 280px; } .w-sm { width: 180px; } .w-date { width: 160px; }
    .expired { color: #c62828; font-weight: 500; } .clickable { cursor: pointer; } .clickable:hover { background: #faf6f1; }`],
})
export class QuotesListComponent implements OnInit {
  private service = inject(QuotesService);
  private customersService = inject(CustomersService);
  private notify = inject(NotifyService);
  private router = inject(Router);
  private route = inject(ActivatedRoute);

  rows = signal<QuoteSummary[]>([]);
  customers = signal<Customer[]>([]);
  total = signal(0);
  loading = signal(false);
  page = 1;
  f: QuoteFilters = { q: '', status: '', customer_id: null, from: '', to: '' };
  cols = ['number', 'customer', 'title', 'total', 'status', 'date', 'valid'];
  statuses = [
    { value: 'draft', label: 'Borrador' }, { value: 'sent', label: 'Enviado' }, { value: 'accepted', label: 'Aceptado' },
    { value: 'rejected', label: 'Rechazado' }, { value: 'expired', label: 'Vencido' },
  ];
  search$ = new Subject<string>();

  constructor() {
    this.search$.pipe(debounceTime(300), takeUntilDestroyed()).subscribe((q) => { this.f.q = q; this.reload(); });
  }

  ngOnInit(): void {
    const qp = this.route.snapshot.queryParamMap;
    if (qp.get('status')) this.f.status = qp.get('status')!;
    if (qp.get('expiring')) this.f.expiring = true;
    this.customersService.list({ per_page: 100 }).subscribe((r) => this.customers.set(r.data));
    this.load();
  }

  reload(): void { this.page = 1; this.load(); }

  load(): void {
    this.loading.set(true);
    this.service.list({ ...this.f, page: this.page }).subscribe({
      next: (r) => { this.rows.set(r.data); this.total.set(r.total); this.loading.set(false); },
      error: (e) => { this.notify.error(e); this.loading.set(false); },
    });
  }

  onPage(e: PageEvent): void { this.page = e.pageIndex + 1; this.load(); }
  open(q: QuoteSummary): void { this.router.navigate(['/quotes', q.id]); }

  isExpired(q: QuoteSummary): boolean {
    if (q.status === 'expired') return true;
    if (q.status !== 'sent' || !q.valid_until) return false;
    return new Date(q.valid_until + 'T23:59:59') < new Date();
  }
}
