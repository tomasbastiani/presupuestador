import { Routes } from '@angular/router';
import { authGuard, guestGuard, ownerGuard } from './core/guards';
import { ShellComponent } from './layout/shell.component';

export const routes: Routes = [
  { path: 'login', canActivate: [guestGuard], loadComponent: () => import('./pages/auth/login.component').then((m) => m.LoginComponent) },
  { path: 'register', canActivate: [guestGuard], loadComponent: () => import('./pages/auth/register.component').then((m) => m.RegisterComponent) },
  {
    path: '',
    component: ShellComponent,
    canActivate: [authGuard],
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
      { path: 'dashboard', loadComponent: () => import('./pages/dashboard/dashboard.component').then((m) => m.DashboardComponent) },
      { path: 'settings', canActivate: [ownerGuard], loadComponent: () => import('./pages/settings/settings.component').then((m) => m.SettingsComponent) },
      { path: 'quotes', loadComponent: () => import('./pages/quotes/quotes-list.component').then((m) => m.QuotesListComponent) },
      { path: 'quotes/new', loadComponent: () => import('./pages/quotes/new-quote.component').then((m) => m.NewQuoteComponent) },
      { path: 'quotes/:id',loadComponent: () => import('./pages/quotes/quote-editor.component').then((m) => m.QuoteEditorComponent) },
      { path: 'customers', loadComponent: () => import('./pages/customers/customers-list.component').then((m) => m.CustomersListComponent) },
      { path: 'customers/:id', loadComponent: () => import('./pages/customers/customer-detail.component').then((m) => m.CustomerDetailComponent) },
      { path: 'catalog', loadComponent: () => import('./pages/catalog/catalog.component').then((m) => m.CatalogComponent) },
      { path: 'catalog/work-items/:id', loadComponent: () => import('./pages/catalog/work-item-editor.component').then((m) => m.WorkItemEditorComponent) },
      { path: 'prices', canActivate: [ownerGuard], loadComponent: () => import('./pages/prices/prices.component').then((m) => m.PricesComponent) },
    ],
  },
  { path: '**', redirectTo: '' },
];
