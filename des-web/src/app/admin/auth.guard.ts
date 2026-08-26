import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';

export const adminAuthGuard: CanActivateFn = () => {
    const router = inject(Router);
    const token = localStorage.getItem('admin_token');
    if (token) {
        return true;
    }
    router.navigate(['/admin/login']);
    return false;
};