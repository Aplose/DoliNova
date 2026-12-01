import { InjectionToken } from '@angular/core';
import { AppDb, createDb } from './db';

export const APP_DB = new InjectionToken<AppDb>('APP_DB', {
  providedIn: 'root',
  factory: () => createDb(),
});
