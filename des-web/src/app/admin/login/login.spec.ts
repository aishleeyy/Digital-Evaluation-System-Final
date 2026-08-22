import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { AdminLogin } from './login';

describe('AdminLogin', () => {
    let component: AdminLogin;
    let fixture: ComponentFixture<AdminLogin>;

    beforeEach(async () => {
        await TestBed.configureTestingModule({
            imports: [AdminLogin],
            providers: [provideRouter([])]
        }).compileComponents();

        fixture = TestBed.createComponent(AdminLogin);
        component = fixture.componentInstance;
        fixture.detectChanges();
    });

    it('should create login component', () => {
        expect(component).toBeTruthy();
    });
});