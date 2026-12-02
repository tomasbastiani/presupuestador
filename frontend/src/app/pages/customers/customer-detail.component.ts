import { Component, OnInit, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatTableModule } from '@angular/material/table';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatDialog } from '@angular/material/dialog';
import { CustomersService } from '../../core/customers.service';
import { Customer } from '../../core/models';
import { ArsPipe, DatePipeAr, StatusLabelPipe } from '../../core/format';
import { CustomerDialogComponent } from './customer-dialog.component';
import { NotifyService } from '../../core/notify.service';

@Component({
  selector: 'app-customer-detail',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatTableModule, MatButtonModule, MatIconModule, ArsPipe, DatePipeAr, StatusLabelPipe],
  template: `
    <div class="page">
      @if (customer(); as c) {
        <div class="page-header">
          <button mat-icon-button routerLink="/customers" aria-label="Volver"><mat-icon>arrow_back</mat-icon></button>
          <h1>{{ c.name }}</h1>
          <button mat-stroked-button (click)="edit(c)"><mat-icon>edit</mat-icon> Editar</button>
          <a mat-flat-button color="primary" [routerLink]="['/quotes/new']" [queryParams]="{ customer_id: c.id }"><mat-icon>add</mat-icon> Nuevo presupuesto</a>
        </div>
        <mat-card>
          <mat-card-content class="info">
            <div><span class="muted">Email</span><br>{{ c.email || '—' }}</div>
            <div><span class="muted">Teléfono</span><br>{{ c.phone || '—' }}</div>
            <div><span class="muted">Dirección</span><br>{{ c.address || '—' }}</div>
            <div><span class="muted">CUIT</span><br>{{ c.cuit || '—' }}</div>
            @if (c.notes) { <div class="span"><span class="muted">Notas</span><br>{{ c.notes }}</div> }
          </mat-card-content>
        </mat-card>
        <mat-card>
          <mat-card-header><mat-card-title>Historial de presupuestos</mat-card-title></mat-card-header>
          <mat-card-content>
            @if (!c.quotes?.length) {
              <div class="empty-state"><mat-icon>description</mat-icon><p>Este cliente todavía no tiene presupuestos.</p></div>
            } @else {
              <div class="table-wrap">
                <table mat-table [dataSource]="c.quotes!">
                  <ng-container matColumnDef="number"><th mat-header-cell *matHeaderCellDef>Número</th>
                    <td mat-cell *matCellDef="let q"><a [routerLink]="['/quotes', q.id]">{{ q.number }} v{{ q.version }}</a></td></ng-container>
                  <ng-container matColumnDef="title"><th mat-header-cell *matHeaderCellDef>Título</th><td mat-cell *matCellDef="let q">{{ q.title }}</td></ng-container>
                  <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th>
                    <td mat-cell *matCellDef="let q"><span class="chip status-{{ q.status }}">{{ q.status | statusLabel }}</span></td></ng-container>
                  <ng-container matColumnDef="date"><th mat-header-cell *matHeaderCellDef>Fecha</th><td mat-cell *matCellDef="let q">{{ q.created_at | fdate }}</td></ng-container>
                  <ng-container matColumnDef="total"><th mat-header-cell *matHeaderCellDef class="num">Total</th><td mat-cell *matCellDef="let q" class="num">{{ q.total | ars }}</td></ng-container>
                  <tr mat-header-row *matHeaderRowDef="cols"></tr>
                  <tr mat-row *matRowDef="let row; columns: cols"></tr>
                </table>
              </div>
            }
          </mat-card-content>
        </mat-card>
      }
    </div>
  `,
  styles: ['.info { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; } .span { grid-column: 1 / -1; }'],
})
export class CustomerDetailComponent implements OnInit {
  id = input.required<string>();
  private service = inject(CustomersService);
  private dialog = inject(MatDialog);
  private notify = inject(NotifyService);
  customer = signal<Customer | null>(null);
  cols = ['number', 'title', 'status', 'date', 'total'];

  ngOnInit(): void { this.load(); }

  load(): void {
    this.service.get(+this.id()).subscribe({ next: (c) => this.customer.set(c), error: (e) => this.notify.error(e) });
  }

  edit(c: Customer): void {
    this.dialog.open(CustomerDialogComponent, { data: c, width: '560px' }).afterClosed().subscribe((r) => r && this.load());
  }
}
