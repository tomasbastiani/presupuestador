import { Routes } from '@angular/router';
import { authGuard, guestGuard } from './core/guards';
import { ShellComponent } from './layout/shell.component';

export const routes: Routes = [
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./pages/auth/login.component').then((m) => m.LoginComponent) },
  { path: 'register', canActivate: [guestGuard], loadComponent: () => import('./pages/auth/register.component').then((m) => m.RegisterComponent) },
  {
    path: '',
    component: ShellComponent,
    canActivate: [authGuard],
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'customers' },
      { path: 'customers', loadComponent: () => import('./pages/customers/customers-list.component').then((m) => m.CustomersListComponent) },
      { path: 'customers/:id', loadComponent: () => import('./pages/customers/customer-detail.component').then((m) => m.CustomerDetailComponent) },
    ],
  },
  { path: '**', redirectTo: '' },
];
