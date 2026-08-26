import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { environment } from '../../environments/environment';

export const adminAuthGuard: CanActivateFn = async () => {
    const router = inject(Router);
    const token = localStorage.getItem('admin_token');

    if (!token) {
        return router.createUrlTree(['/admin/login']);
    }

    try {
        const response = await fetch(
            `${environment.apiBaseUrl}/admin/me`,
            {
                headers: {
                    Authorization: `Bearer ${token}`,
                    Accept: 'application/json'
                }
            }
        );

        if (response.ok) {
            return true;
        }
    } catch {
        // A disconnected API must not render a misleading empty dashboard.
    }

    localStorage.removeItem('admin_token');
    return router.createUrlTree(['/admin/login']);
};
