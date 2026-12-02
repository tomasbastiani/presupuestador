import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { MatTableModule } from '@angular/material/table';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatDialog } from '@angular/material/dialog';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatCardModule } from '@angular/material/card';
import { Subject, debounceTime } from 'rxjs';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { CustomersService } from '../../core/customers.service';
import { Customer } from '../../core/models';
import { CustomerDialogComponent } from './customer-dialog.component';
import { ConfirmDialogComponent } from '../../shared/confirm-dialog.component';
import { NotifyService } from '../../core/notify.service';

@Component({
  selector: 'app-customers-list',
  standalone: true,
  imports: [FormsModule, RouterLink, MatTableModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatPaginatorModule, MatProgressBarModule, MatCardModule],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Clientes</h1>
        <mat-form-field class="search">
          <mat-label>Buscar</mat-label>
          <input matInput [ngModel]="q" (ngModelChange)="search$.next($event)" />
          <mat-icon matSuffix>search</mat-icon>
        </mat-form-field>
        <button mat-flat-button color="primary" (click)="edit()"><mat-icon>person_add</mat-icon> Nuevo cliente</button>
      </div>
      <mat-card>
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        @if (!loading() && rows().length === 0) {
          <div class="empty-state"><mat-icon>people</mat-icon><p>{{ q ? 'No hay clientes que coincidan con la búsqueda.' : 'Todavía no cargaste clientes.' }}</p></div>
        } @else {
          <div class="table-wrap">
            <table mat-table [dataSource]="rows()">
              <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Nombre</th>
                <td mat-cell *matCellDef="let c"><a [routerLink]="['/customers', c.id]">{{ c.name }}</a></td></ng-container>
              <ng-container matColumnDef="email"><th mat-header-cell *matHeaderCellDef>Email</th><td mat-cell *matCellDef="let c">{{ c.email || '—' }}</td></ng-container>
              <ng-container matColumnDef="phone"><th mat-header-cell *matHeaderCellDef>Teléfono</th><td mat-cell *matCellDef="let c">{{ c.phone || '—' }}</td></ng-container>
              <ng-container matColumnDef="quotes"><th mat-header-cell *matHeaderCellDef class="num">Presupuestos</th><td mat-cell *matCellDef="let c" class="num">{{ c.quotes_count }}</td></ng-container>
              <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
                <td mat-cell *matCellDef="let c" class="num">
                  <button mat-icon-button (click)="edit(c)" aria-label="Editar"><mat-icon>edit</mat-icon></button>
                  <button mat-icon-button (click)="remove(c)" aria-label="Eliminar"><mat-icon>delete</mat-icon></button>
                </td></ng-container>
              <tr mat-header-row *matHeaderRowDef="cols"></tr>
              <tr mat-row *matRowDef="let row; columns: cols"></tr>
            </table>
          </div>
          <mat-paginator [length]="total()" [pageSize]="20" [pageIndex]="page - 1" [hidePageSize]="true" (page)="onPage($event)" />
        }
      </mat-card>
    </div>
  `,
  styles: ['.search { width: 260px; }'],
})
export class CustomersListComponent implements OnInit {
  private service = inject(CustomersService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  rows = signal<Customer[]>([]);
  total = signal(0);
  loading = signal(false);
  q = '';
  page = 1;
  cols = ['name', 'email', 'phone', 'quotes', 'actions'];
  search$ = new Subject<string>();

  constructor() {
    this.search$.pipe(debounceTime(300), takeUntilDestroyed()).subscribe((q) => { this.q = q; this.page = 1; this.load(); });
  }

  ngOnInit(): void { this.load(); }

  load(): void {
    this.loading.set(true);
    this.service.list({ q: this.q, page: this.page }).subscribe({
      next: (r) => { this.rows.set(r.data); this.total.set(r.total); this.loading.set(false); },
      error: (e) => { this.notify.error(e); this.loading.set(false); },
    });
  }

  onPage(e: PageEvent): void { this.page = e.pageIndex + 1; this.load(); }

  edit(c?: Customer): void {
    this.dialog.open(CustomerDialogComponent, { data: c ?? null, width: '560px' }).afterClosed().subscribe((r) => {
      if (r) { this.notify.ok('Cliente guardado.'); this.load(); }
    });
  }

  remove(c: Customer): void {
    this.dialog.open(ConfirmDialogComponent, { data: { title: 'Eliminar cliente', message: `¿Eliminar a ${c.name}?`, confirm: 'Eliminar', danger: true } })
      .afterClosed().subscribe((ok) => {
        if (!ok) return;
        this.service.remove(c.id).subscribe({ next: () => { this.notify.ok('Cliente eliminado.'); this.load(); }, error: (e) => this.notify.error(e) });
      });
  }
}
