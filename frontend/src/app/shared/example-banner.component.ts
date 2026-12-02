import { Component, input } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';

@Component({
  selector: 'app-example-banner',
  standalone: true,
  imports: [MatIconModule],
  template: `
    @if (show()) {
      <div class="banner-example" role="note">
        <mat-icon>warning_amber</mat-icon>
        <span><strong>Precios de ejemplo — actualizar antes de usar.</strong>
          Las fórmulas y rendimientos del catálogo también son de ejemplo y deben ser revisados por un profesional del rubro.</span>
      </div>
    }
  `,
})
export class ExampleBannerComponent {
  show = input(true);
}
