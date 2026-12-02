import { Component, computed, inject } from '@angular/core';
import { BreakpointObserver } from '@angular/cdk/layout';
import { toSignal } from '@angular/core/rxjs-interop';
import { map } from 'rxjs';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatToolbarModule } from '@angular/material/toolbar';
import { MatListModule } from '@angular/material/list';
import { MatIconModule } from '@angular/material/icon';
import { MatButtonModule } from '@angular/material/button';
import { MatMenuModule } from '@angular/material/menu';
import { AuthService } from '../core/auth.service';

interface NavItem { path: string; label: string; icon: string; owner?: boolean; exact?: boolean }

@Component({
  selector: 'app-shell',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, MatSidenavModule, MatToolbarModule, MatListModule, MatIconModule, MatButtonModule, MatMenuModule],
  template: `
    <mat-sidenav-container class="container">
      <mat-sidenav #nav [mode]="isMobile() ? 'over' : 'side'" [opened]="!isMobile()" class="sidenav">
        <div class="brand">
          <mat-icon>request_quote</mat-icon>
          <span>Presupuestador</span>
        </div>
        <mat-nav-list>
          @for (item of visibleNav(); track item.path) {
            <a mat-list-item [routerLink]="item.path" routerLinkActive="active" [routerLinkActiveOptions]="{ exact: !!item.exact }"
               (click)="isMobile() && nav.close()">
              <mat-icon matListItemIcon>{{ item.icon }}</mat-icon>
              <span matListItemTitle>{{ item.label }}</span>
            </a>
          }
        </mat-nav-list>
      </mat-sidenav>
      <mat-sidenav-content>
        <mat-toolbar color="primary" class="toolbar">
          @if (isMobile()) {
            <button mat-icon-button (click)="nav.toggle()" aria-label="Menú"><mat-icon>menu</mat-icon></button>
          }
          <span class="company">{{ auth.company()?.name }}</span>
          <span class="grow"></span>
          <button mat-button [matMenuTriggerFor]="menu">
            <mat-icon>account_circle</mat-icon>
            <span class="hide-xs">{{ auth.user()?.name }}</span>
          </button>
          <mat-menu #menu="matMenu">
            <div class="menu-info">{{ auth.user()?.email }}<br><small>{{ auth.isOwner() ? 'Dueño' : 'Presupuestista' }}</small></div>
            <button mat-menu-item (click)="auth.logout()"><mat-icon>logout</mat-icon>Cerrar sesión</button>
          </mat-menu>
        </mat-toolbar>
        <router-outlet />
      </mat-sidenav-content>
    </mat-sidenav-container>
  `,
  styles: [`
    .container { height: 100vh; }
    .sidenav { width: 230px; background: #2b1d14; color: #f5ede6; }
    .sidenav a { color: #f5ede6 !important; }
    .sidenav mat-icon { color: #f2c27b !important; }
    .sidenav a.active { background: rgba(255,255,255,.12); }
    .brand { display: flex; align-items: center; gap: 8px; padding: 18px 16px; font-size: 18px; font-weight: 500; color: #f2c27b; }
    .toolbar { position: sticky; top: 0; z-index: 10; }
    .company { font-weight: 500; }
    .grow { flex: 1 1 auto; }
    .menu-info { padding: 8px 16px; font-size: 13px; color: #555; }
    @media (max-width: 600px) { .hide-xs { display: none; } }
  `],
})
export class ShellComponent {
  auth = inject(AuthService);
  private bp = inject(BreakpointObserver);
  isMobile = toSignal(this.bp.observe('(max-width: 900px)').pipe(map((r) => r.matches)), { initialValue: false });

  private nav: NavItem[] = [
    { path: '/dashboard', label: 'Tablero', icon: 'dashboard' },
    { path: '/quotes/new', label: 'Nuevo presupuesto', icon: 'auto_awesome', exact: true },
    { path: '/quotes', label: 'Presupuestos', icon: 'description', exact: true },
    { path: '/customers', label: 'Clientes', icon: 'people' },
    { path: '/catalog', label: 'Catálogo', icon: 'category' },
    { path: '/prices', label: 'Precios', icon: 'sell', owner: true },
    { path: '/settings', label: 'Configuración', icon: 'settings', owner: true },
  ];

  visibleNav = computed(() => this.nav.filter((n) => !n.owner || this.auth.isOwner()));
}
