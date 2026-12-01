import { bootstrapApplication } from '@angular/platform-browser';
import { appConfig } from './app/app.config';
import { App } from './app/app';

// public/app.php (device mode) does not inject a runtime config: detect it from the URL so the
// gateway uses the device transport (token header, no session cookie) from the very first call.
if (!window.__DOLINOVA__ && /\/public\/app\.php/.test(location.pathname)) {
  window.__DOLINOVA__ = { mode: 'device' };
}

bootstrapApplication(App, appConfig).catch((err) => console.error(err));
