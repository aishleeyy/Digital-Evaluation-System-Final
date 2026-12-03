import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterOutlet } from '@angular/router';
import { SystemPausedOverlay } from './core/system-paused-overlay';

@Component({
  selector: 'app-root',
  standalone: true,
  imports: [CommonModule, RouterOutlet, SystemPausedOverlay],
  templateUrl: './app.html',
  styleUrls: ['./app.scss']
})
export class App {
}