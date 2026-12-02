import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { CompanyService } from '../../core/company.service';
import { AuthService } from '../../core/auth.service';
import { NotifyService } from '../../core/notify.service';
import { Dashboard } from '../../core/models';
import { ArsPipe, DatePipeAr, NumPipe } from '../../core/format';
import { ExampleBannerComponent } from '../../shared/example-banner.component';

@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatIconModule, MatButtonModule, MatProgressBarModule, ArsPipe, DatePipeAr, NumPipe, ExampleBannerComponent],
  template: `
    <div class="page">
      <div class="page-header">
        <h1>Tablero</h1>
        <a mat-flat-button color="primary" routerLink="/quotes/new"><mat-icon>auto_awesome</mat-icon> Nuevo presupuesto</a>
      </div>
      @if (!d()) { <mat-progress-bar mode="indeterminate" /> }
      @if (d(); as d) {
        <app-example-banner [show]="d.example_prices" />
        @if (d.stale_prices > 0) {
          <div class="banner-example">
            <mat-icon>schedule</mat-icon>
            <span class="grow">Hay <strong>{{ d.stale_prices }}</strong> precio(s) desactualizado(s) o sin cargar.</span>
            @if (auth.isOwner()) { <a mat-button routerLink="/prices" [queryParams]="{ stale: 1 }">Revisar precios</a> }
          </div>
        }
        @if (d.expiring_soon.length) {
          <div class="banner-warn">
            <mat-icon>event_busy</mat-icon>
            <span class="grow"><strong>{{ d.expiring_soon.length }}</strong> presupuesto(s) enviado(s) vencen en los próximos 3 días.</span>
          </div>
        }

        <h2 class="month">{{ d.month.label }}</h2>
        <div class="kpis">
          <mat-card class="kpi"><div class="k-label">Creados</div><div class="k-value">{{ d.month.created }}</div></mat-card>
          <mat-card class="kpi"><div class="k-label">Enviados</div><div class="k-value">{{ d.month.sent }}</div></mat-card>
          <mat-card class="kpi"><div class="k-label">Aceptados</div><div class="k-value">{{ d.month.accepted }}</div></mat-card>
          <mat-card class="kpi"><div class="k-label">Tasa de aceptación</div>
            <div class="k-value">{{ d.month.acceptance_rate === null ? '—' : (d.month.acceptance_rate | num:1) + ' %' }}</div>
            <div class="k-sub">aceptados ÷ decididos ({{ d.month.accepted }} de {{ d.month.accepted + d.month.rejected }})</div></mat-card>
          <mat-card class="kpi"><div class="k-label">Tiempo promedio hasta el envío</div>
            <div class="k-value">{{ d.avg_hours_to_send === null ? '—' : (d.avg_hours_to_send | num:1) + ' h' }}</div></mat-card>
        </div>

        <div class="grid2">
          <mat-card>
            <mat-card-header><mat-card-title>Monto presupuestado vs. aceptado</mat-card-title><mat-card-subtitle>Enviados y aceptados en el mes</mat-card-subtitle></mat-card-header>
            <mat-card-content>
              <div class="bar-row"><span class="b-label">Presupuestado</span><div class="b-track"><div class="b-fill quoted" [style.width.%]="pct(d.amounts.quoted)"></div></div><span class="b-val">{{ d.amounts.quoted | ars }}</span></div>
              <div class="bar-row"><span class="b-label">Aceptado</span><div class="b-track"><div class="b-fill accepted" [style.width.%]="pct(d.amounts.accepted)"></div></div><span class="b-val">{{ d.amounts.accepted | ars }}</span></div>
            </mat-card-content>
          </mat-card>
          <mat-card>
            <mat-card-header><mat-card-title>Partidas más presupuestadas</mat-card-title><mat-card-subtitle>Últimos 90 días</mat-card-subtitle></mat-card-header>
            <mat-card-content>
              @for (t of d.top_work_items; track t.code) {
                <div class="bar-row"><span class="b-label wide">{{ t.name }}</span>
                  <div class="b-track"><div class="b-fill quoted" [style.width.%]="t.count / d.top_work_items[0].count * 100"></div></div><span class="b-val">{{ t.count }}</span></div>
              }
              @if (!d.top_work_items.length) { <p class="muted">Todavía no hay datos.</p> }
            </mat-card-content>
          </mat-card>
        </div>

        <mat-card>
          <mat-card-header><mat-card-title>Presupuestos por vencer (próximos 3 días)</mat-card-title></mat-card-header>
          <mat-card-content>
            @for (q of d.expiring_soon; track q.id) {
              <div class="row exp"><a [routerLink]="['/quotes', q.id]">{{ q.number }} v{{ q.version }}</a>
                <span class="grow">{{ q.customer?.name || 'Sin cliente' }} — {{ q.title }}</span>
                <span>{{ q.total | ars }}</span><span class="due">vence {{ q.valid_until | fdate }}</span></div>
            }
            @if (!d.expiring_soon.length) { <p class="muted">No hay presupuestos por vencer.</p> }
          </mat-card-content>
        </mat-card>
      }
    </div>
  `,
  styles: [`.month { font-size: 16px; font-weight: 500; text-transform: capitalize; margin: 8px 0; color: #5d3a12; }
    .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .kpi { padding: 14px 16px; margin: 0 !important; } .k-label { color: #6b6b6b; font-size: 13px; } .k-value { font-size: 28px; font-weight: 500; color: #3e2723; margin-top: 4px; }
    .k-sub { font-size: 11px; color: #888; }
    .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; } @media (max-width: 900px) { .grid2 { grid-template-columns: 1fr; } }
    .bar-row { display: flex; align-items: center; gap: 10px; margin: 10px 0; } .b-label { width: 110px; font-size: 13px; } .b-label.wide { width: 220px; }
    .b-track { flex: 1; height: 14px; background: #f0ebe5; border-radius: 7px; overflow: hidden; } .b-fill { height: 100%; border-radius: 7px; }
    .quoted { background: #b45309; } .accepted { background: #2e7d32; } .b-val { min-width: 120px; text-align: right; font-variant-numeric: tabular-nums; }
    .exp { padding: 6px 0; border-bottom: 1px solid #f0ebe5; } .due { color: #c62828; font-weight: 500; }`],
})
export class DashboardComponent implements OnInit {
  private service = inject(CompanyService);
  private notify = inject(NotifyService);
  auth = inject(AuthService);
  d = signal<Dashboard | null>(null);

  ngOnInit(): void {
    this.service.dashboard().subscribe({ next: (d) => this.d.set(d), error: (e) => this.notify.error(e) });
  }

  pct(v: string): number {
    const d = this.d();
    const max = Math.max(Number(d?.amounts.quoted ?? 0), Number(d?.amounts.accepted ?? 0));
    return max ? (Number(v) / max) * 100 : 0;
  }
}
