import {
  ApplicationConfig,
  inject,
  provideAppInitializer,
  provideBrowserGlobalErrorListeners,
  provideZonelessChangeDetection,
} from '@angular/core';
import { provideAnimations } from '@angular/platform-browser/animations';
import { provideRouter, withHashLocation, withInMemoryScrolling } from '@angular/router';
import { provideCharts, withDefaultRegisterables } from 'ng2-charts';
import { routes } from './app.routes';
import { BootService } from './core/boot.service';

export const appConfig: ApplicationConfig = {
  providers: [
    // Zoneless is mandatory (no zone.js): UI state lives in signals, views are OnPush.
    provideZonelessChangeDetection(),
    provideAnimations(),
    provideBrowserGlobalErrorListeners(),
    provideCharts(withDefaultRegisterables()),
    // Hash routing: the app is served by PHP loaders (index.php, public/app.php) that cannot
    // rewrite deep links (/societe/42) — `#/societe/42` always resolves to the same PHP page.
    // Disable scroll restoration so switching Paramétrage tabs does not jump the viewport.
    provideRouter(
      routes,
      withHashLocation(),
      withInMemoryScrolling({ scrollPositionRestoration: 'disabled', anchorScrolling: 'disabled' }),
    ),
    provideAppInitializer(async () => {
      const boot = inject(BootService);
      await boot.initLocal(); // IndexedDB only: never blocks on the network
      void boot.start(); // whoami, catalog, push outbox, pull
    }),
  ],
};
