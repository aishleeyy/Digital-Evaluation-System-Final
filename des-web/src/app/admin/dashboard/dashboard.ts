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
    constructor(private router: Router) { }

    logout(): void {
        localStorage.removeItem('admin_token');
        this.router.navigate(['/admin/login']);
    }
}