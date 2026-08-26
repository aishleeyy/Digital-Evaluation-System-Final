import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';

@Component({
    selector: 'app-admin-dashboard',
    standalone: true,
    imports: [CommonModule, RouterOutlet, RouterLink, RouterLinkActive],
    templateUrl: './dashboard.html',
    styleUrls: ['./dashboard.scss']
})
export class AdminDashboard {
    pageEntering = true;

    constructor(private router: Router) { }

    onRouteActivated(): void {
        this.pageEntering = false;
        requestAnimationFrame(() => {
            requestAnimationFrame(() => this.pageEntering = true);
        });
    }

    logout(): void {
        localStorage.removeItem('admin_token');
        this.router.navigate(['/admin/login']);
    }
}
