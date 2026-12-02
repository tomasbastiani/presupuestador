import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatCardModule } from '@angular/material/card';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatTabsModule } from '@angular/material/tabs';
import { MatTableModule } from '@angular/material/table';
import { MatDialog } from '@angular/material/dialog';
import { CompanyService } from '../../core/company.service';
import { AuthService } from '../../core/auth.service';
import { NotifyService } from '../../core/notify.service';
import { Company, User } from '../../core/models';
import { formatNum, parseDecimal } from '../../core/format';
import { FormDialogComponent } from '../../shared/form-dialog.component';

@Component({
  selector: 'app-settings',
  standalone: true,
  imports: [FormsModule, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSlideToggleModule, MatTabsModule, MatTableModule],
  template: `
    <div class="page">
      <div class="page-header"><h1>Configuración</h1></div>
      <mat-tab-group>
        <mat-tab label="Empresa y presupuestos">
          @if (c) {
            <div class="layout">
              <mat-card>
                <mat-card-header><mat-card-title>Datos de la empresa y marca</mat-card-title></mat-card-header>
                <mat-card-content>
                  <div class="grid">
                    <mat-form-field class="span2"><mat-label>Nombre</mat-label><input matInput [(ngModel)]="c.name" /></mat-form-field>
                    <mat-form-field><mat-label>CUIT</mat-label><input matInput [(ngModel)]="c.cuit" /></mat-form-field>
                    <mat-form-field><mat-label>Teléfono</mat-label><input matInput [(ngModel)]="c.phone" /></mat-form-field>
                    <mat-form-field class="span2"><mat-label>Dirección</mat-label><input matInput [(ngModel)]="c.address" /></mat-form-field>
                    <mat-form-field><mat-label>Email</mat-label><input matInput [(ngModel)]="c.email" /></mat-form-field>
                    <mat-form-field><mat-label>Color de marca</mat-label><input matInput type="color" [(ngModel)]="c.primary_color" /></mat-form-field>
                  </div>
                  <div class="row">
                    <button mat-stroked-button (click)="logoInput.click()"><mat-icon>image</mat-icon> {{ logoPreview() ? 'Cambiar logo' : 'Subir logo' }}</button>
                    <input #logoInput type="file" accept="image/png,image/jpeg" hidden (change)="onLogo($event)" />
                    @if (logoPreview()) { <button mat-button (click)="removeLogo()">Quitar logo</button> }
                    <span class="muted small">PNG o JPG, hasta 2 MB.</span>
                  </div>
                </mat-card-content>
              </mat-card>

              <mat-card class="preview-card">
                <mat-card-header><mat-card-title>Vista previa del encabezado del PDF</mat-card-title></mat-card-header>
                <mat-card-content>
                  <div class="pdf-head" [style.border-bottom-color]="c.primary_color">
                    <div>
                      @if (logoPreview()) { <img [src]="logoPreview()" alt="Logo" class="logo" /> }
                      <div class="cname" [style.color]="c.primary_color">{{ c.name }}</div>
                      <div class="muted small">@if (c.cuit) { CUIT {{ c.cuit }}<br> } {{ c.address }}<br>{{ c.phone }} {{ c.email ? '· ' + c.email : '' }}</div>
                    </div>
                    <div class="right"><strong>PRESUPUESTO</strong><br><span class="small">N.º {{ c.quote_number_prefix }}-{{ year }}-0001 · versión 1</span></div>
                  </div>
                </mat-card-content>
              </mat-card>
            </div>

            <mat-card>
              <mat-card-header><mat-card-title>Cálculo y validez</mat-card-title></mat-card-header>
              <mat-card-content>
                <div class="grid4">
                  <mat-form-field><mat-label>Margen por defecto (sobre costo)</mat-label><input matInput inputmode="decimal" [(ngModel)]="nums.margin" /><span matTextSuffix>%</span></mat-form-field>
                  <mat-form-field><mat-label>IVA</mat-label><input matInput inputmode="decimal" [(ngModel)]="nums.iva" /><span matTextSuffix>%</span></mat-form-field>
                  <mat-form-field><mat-label>Validez de los presupuestos</mat-label><input matInput type="number" [(ngModel)]="c.quote_validity_days" /><span matTextSuffix>días</span></mat-form-field>
                  <mat-form-field><mat-label>Precio desactualizado después de</mat-label><input matInput type="number" [(ngModel)]="c.stale_price_days" /><span matTextSuffix>días</span></mat-form-field>
                  <mat-form-field><mat-label>Horas de trabajo por día</mat-label><input matInput inputmode="decimal" [(ngModel)]="nums.hours" /></mat-form-field>
                  <mat-form-field><mat-label>Prefijo de numeración</mat-label><input matInput [(ngModel)]="c.quote_number_prefix" /></mat-form-field>
                </div>
                <mat-slide-toggle [(ngModel)]="c.prices_include_iva">Los precios cargados incluyen IVA</mat-slide-toggle>
                <p class="muted small">Si están activados, los precios se netean (÷ 1 + IVA) antes de aplicar el margen y el IVA del presupuesto.</p>
              </mat-card-content>
            </mat-card>

            <mat-card>
              <mat-card-header><mat-card-title>Textos del PDF</mat-card-title></mat-card-header>
              <mat-card-content>
                <mat-form-field class="full"><mat-label>Condiciones generales</mat-label><textarea matInput rows="4" [(ngModel)]="c.general_conditions_text"></textarea></mat-form-field>
                <mat-form-field class="full"><mat-label>Forma de pago</mat-label><textarea matInput rows="2" [(ngModel)]="c.payment_terms_text"></textarea></mat-form-field>
              </mat-card-content>
            </mat-card>
            <button mat-flat-button color="primary" (click)="save()" [disabled]="saving()"><mat-icon>save</mat-icon> Guardar configuración</button>
          }
        </mat-tab>

        <mat-tab label="Usuarios">
          <mat-card>
            <div class="row mt mb"><span class="grow"></span><button mat-flat-button color="primary" (click)="editUser()"><mat-icon>person_add</mat-icon> Nuevo usuario</button></div>
            <table mat-table [dataSource]="users()">
              <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Nombre</th><td mat-cell *matCellDef="let u">{{ u.name }}</td></ng-container>
              <ng-container matColumnDef="email"><th mat-header-cell *matHeaderCellDef>Email</th><td mat-cell *matCellDef="let u">{{ u.email }}</td></ng-container>
              <ng-container matColumnDef="role"><th mat-header-cell *matHeaderCellDef>Rol</th><td mat-cell *matCellDef="let u">{{ u.role === 'owner' ? 'Dueño' : 'Presupuestista' }}</td></ng-container>
              <ng-container matColumnDef="active"><th mat-header-cell *matHeaderCellDef>Estado</th><td mat-cell *matCellDef="let u">{{ u.is_active ? 'Activo' : 'Inactivo' }}</td></ng-container>
              <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
                <td mat-cell *matCellDef="let u" class="num">
                  <button mat-icon-button (click)="editUser(u)" aria-label="Editar"><mat-icon>edit</mat-icon></button>
                  @if (u.is_active && u.id !== auth.user()?.id) { <button mat-icon-button (click)="deactivate(u)" aria-label="Desactivar"><mat-icon>person_off</mat-icon></button> }
                </td></ng-container>
              <tr mat-header-row *matHeaderRowDef="cols"></tr>
              <tr mat-row *matRowDef="let row; columns: cols"></tr>
            </table>
          </mat-card>
        </mat-tab>
      </mat-tab-group>
    </div>
  `,
  styles: [`.layout { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-top: 16px; } @media (max-width: 1000px) { .layout { grid-template-columns: 1fr; } }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 12px; } .span2 { grid-column: span 2; }
    .grid4 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 4px 12px; }
    .pdf-head { display: flex; justify-content: space-between; border-bottom: 3px solid; padding: 12px; background: #fff; gap: 12px; }
    .logo { max-height: 50px; max-width: 160px; display: block; margin-bottom: 4px; } .cname { font-size: 20px; font-weight: bold; } .right { text-align: right; }`],
})
export class SettingsComponent implements OnInit {
  private service = inject(CompanyService);
  private notify = inject(NotifyService);
  private dialog = inject(MatDialog);
  auth = inject(AuthService);

  c: Company | null = null;
  nums = { margin: '', iva: '', hours: '' };
  users = signal<User[]>([]);
  logoPreview = signal<string | null>(null);
  saving = signal(false);
  cols = ['name', 'email', 'role', 'active', 'actions'];
  year = new Date().getFullYear();
  private logoFile: File | null = null;
  private removeLogoFlag = false;

  ngOnInit(): void {
    this.service.get().subscribe({ next: (c) => this.setCompany(c), error: (e) => this.notify.error(e) });
    this.loadUsers();
  }

  private setCompany(c: Company): void {
    this.c = { ...c };
    this.nums = { margin: formatNum(c.default_margin_pct), iva: formatNum(c.iva_pct), hours: formatNum(c.work_hours_per_day) };
    this.logoFile = null;
    this.removeLogoFlag = false;
    if (c.logo_path) {
      this.service.logo().subscribe({ next: (b) => this.logoPreview.set(URL.createObjectURL(b)), error: () => this.logoPreview.set(null) });
    } else {
      this.logoPreview.set(null);
    }
  }

  loadUsers(): void { this.service.users().subscribe((r) => this.users.set(r.data)); }

  onLogo(ev: Event): void {
    const f = (ev.target as HTMLInputElement).files?.[0];
    if (!f) return;
    this.logoFile = f;
    this.removeLogoFlag = false;
    this.logoPreview.set(URL.createObjectURL(f));
  }

  removeLogo(): void { this.logoFile = null; this.removeLogoFlag = true; this.logoPreview.set(null); }

  save(): void {
    if (!this.c) return;
    const margin = parseDecimal(this.nums.margin), iva = parseDecimal(this.nums.iva), hours = parseDecimal(this.nums.hours);
    if (margin === null || iva === null || hours === null) { this.notify.error(null, 'Revisá margen, IVA y horas por día.'); return; }
    this.saving.set(true);
    this.service.update({ ...this.c, default_margin_pct: String(margin), iva_pct: String(iva), work_hours_per_day: String(hours) }, this.logoFile, this.removeLogoFlag).subscribe({
      next: (c) => { this.setCompany(c); this.auth.company.set(c); this.saving.set(false); this.notify.ok('Configuración guardada.'); },
      error: (e) => { this.saving.set(false); this.notify.error(e); },
    });
  }

  editUser(u?: User): void {
    this.dialog.open(FormDialogComponent, {
      width: '520px',
      data: {
        title: u ? 'Editar usuario' : 'Nuevo usuario',
        fields: [
          { key: 'name', label: 'Nombre', type: 'text', required: true },
          { key: 'email', label: 'Email', type: 'text', required: true },
          { key: 'role', label: 'Rol', type: 'select', required: true, options: [{ value: 'estimator', label: 'Presupuestista' }, { value: 'owner', label: 'Dueño' }] },
          { key: 'password', label: u ? 'Nueva contraseña (opcional)' : 'Contraseña (mín. 8)', type: 'text', required: !u },
          { key: 'is_active', label: 'Activo', type: 'bool' },
        ],
        value: u ? { ...u, password: '' } : { role: 'estimator', is_active: true },
        save: (v: Record<string, unknown>) => this.service.saveUser({ ...(v as Partial<User>), id: u?.id, password: (v['password'] as string) || undefined }),
      },
    }).afterClosed().subscribe((r) => { if (r) { this.notify.ok('Usuario guardado.'); this.loadUsers(); } });
  }

  deactivate(u: User): void {
    this.service.deactivateUser(u.id).subscribe({ next: () => { this.notify.ok('Usuario desactivado.'); this.loadUsers(); }, error: (e) => this.notify.error(e) });
  }
}
