import { bootstrapApplication } from '@angular/platform-browser';
import { appConfig } from './app/app.config';
import { App } from './app/app';

// public/app.php (device mode) does not inject a runtime config: detect it from the URL so the
// gateway uses the device transport (token header, no session cookie) from the very first call.
if (!window.__DOLINOVA__ && /\/public\/app\.php/.test(location.pathname)) {
  window.__DOLINOVA__ = { mode: 'device' };
}

// Session shell must be module index.php (injects entity/scope). A reload on /app/browser/
// serves the static build without __DOLINOVA__ → ENTITY_MISMATCH on every write.
// Path is …/dolinova/app/browser/ → ../../index.php = …/dolinova/index.php (NOT app/index.php).
if (!window.__DOLINOVA__?.mode && /\/app\/browser(\/|$)/.test(location.pathname)) {
  const hash = location.hash || '#/home';
  location.replace(new URL('../../index.php', location.href).pathname + hash);
} else {
  bootstrapApplication(App, appConfig).catch((err) => console.error(err));
}
