import { TestBed } from '@angular/core/testing';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';
import { AuthService } from './auth.service';
import { QuotesService } from './quotes.service';
import { authInterceptor } from './auth.interceptor';

describe('servicios', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [provideRouter([{ path: '**', children: [] }]), provideHttpClient(withInterceptors([authInterceptor])), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('AuthService guarda el token y el interceptor lo envía', () => {
    const auth = TestBed.inject(AuthService);
    auth.login('owner@demo.test', 'password').subscribe();
    http.expectOne('/api/v1/auth/login').flush({ token: 'abc', user: { id: 1, role: 'owner' }, company: { id: 1 } });
    expect(auth.isOwner()).toBeTrue();
    expect(auth.token).toBe('abc');

    TestBed.inject(QuotesService).get(5).subscribe();
    const req = http.expectOne('/api/v1/quotes/5');
    expect(req.request.headers.get('Authorization')).toBe('Bearer abc');
    req.flush({});
  });

  it('un 401 limpia la sesión', () => {
    const auth = TestBed.inject(AuthService);
    localStorage.setItem('presupuestador.token', 'viejo');
    TestBed.inject(QuotesService).list().subscribe({ error: () => undefined });
    http.expectOne((r) => r.url === '/api/v1/quotes').flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });
    expect(auth.token).toBeNull();
  });

  it('QuotesService.interpret envía multipart con texto y cliente', () => {
    TestBed.inject(QuotesService).interpret({ text: 'Pintar paredes de 40 m2', customer_id: 3 }).subscribe();
    const req = http.expectOne('/api/v1/quotes/interpret');
    const body = req.request.body as FormData;
    expect(body.get('text')).toBe('Pintar paredes de 40 m2');
    expect(body.get('customer_id')).toBe('3');
    req.flush({ id: 1 });
  });

  it('QuotesService.list omite filtros vacíos', () => {
    TestBed.inject(QuotesService).list({ status: 'sent', q: '', customer_id: null }).subscribe();
    const req = http.expectOne((r) => r.url === '/api/v1/quotes');
    expect(req.request.params.get('status')).toBe('sent');
    expect(req.request.params.has('q')).toBeFalse();
    expect(req.request.params.has('customer_id')).toBeFalse();
    req.flush({ data: [], total: 0 });
  });
});
