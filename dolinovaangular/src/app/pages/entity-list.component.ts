import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ConnectivityService } from '../core/connectivity.service';
import { GatewayService } from '../core/gateway.service';
import { MetaService } from '../core/meta.service';
import { Schema, SchemaField } from '../core/models';
import { ListPage, ListRow, ObjectDataService } from '../core/object-data.service';
import { OutboxService } from '../core/outbox.service';
import { SyncService } from '../core/sync.service';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';
import { isAutoCode, widgetOf } from '../ui/schema-utils';

/** Generic collection: card grid only (no Dolibarr-style data table). */
@Component({
  selector: 'dn-entity-list',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatPaginatorModule,
    MatCardModule,
    MatChipsModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatProgressBarModule,
    TranslatePipe,
  ],
  templateUrl: './entity-list.component.html',
  styleUrl: './entity-list.component.scss',
})
export class EntityListComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly meta = inject(MetaService);
  private readonly data = inject(ObjectDataService);
  private readonly connectivity = inject(ConnectivityService);
  private readonly gateway = inject(GatewayService);
  private readonly outbox = inject(OutboxService);
  private readonly sync = inject(SyncService);
  private readonly i18n = inject(I18nService);

  /** Reactive: same `:element` route reuses this component when switching tiers → products. */
  private readonly params = toSignal(this.route.paramMap, { initialValue: this.route.snapshot.paramMap });
  private readonly dataMap = toSignal(this.route.data, { initialValue: this.route.snapshot.data });
  readonly element = computed(
    () =>
      (this.dataMap()?.['element'] as string | undefined) ??
      this.params()?.get('element') ??
      '',
  );

  readonly search = signal('');
  readonly sortField = signal('ref');
  readonly sortDir = signal<'asc' | 'desc'>('asc');
  readonly pageIndex = signal(0);
  readonly pageSize = signal(24);

  readonly schema = signal<Schema | null>(null);
  readonly page = signal<ListPage>({ rows: [], total: 0, source: 'server' });
  readonly loading = signal(false);

  readonly catalogObject = computed(() => this.meta.catalog()?.objects.find((o) => o.element === this.element()));
  readonly title = computed(() => this.catalogObject()?.label ?? this.element());
  readonly avatarIcon = computed(() => this.catalogObject()?.icon || 'folder');

  /** Fields usable for sort / secondary card lines. */
  readonly sortFields = computed<SchemaField[]>(() => {
    const fields = (this.schema()?.fields ?? [])
      .filter((f) => f.visible !== false && !['textarea', 'html'].includes(widgetOf(f)))
      .sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
    const fallback = this.schema()?.object?.refField || 'ref';
    return fields.length ? fields : [{ key: fallback, type: 'varchar', label: 'Ref', position: 0 }];
  });

  readonly canCreate = computed(() => {
    const r = this.gateway.whoamiData()?.rights?.[this.element()];
    return r ? r['creer'] !== false : true;
  });

  private reqToken = 0;
  private searchTimer: ReturnType<typeof setTimeout> | null = null;
  private schemaToken = 0;

  constructor() {
    // Reload schema whenever the element param changes (component instance is reused).
    effect(() => {
      const el = this.element();
      if (!el) {
        return;
      }
      const token = ++this.schemaToken;
      untracked(() => {
        this.search.set('');
        this.pageIndex.set(0);
        this.sortField.set('ref');
        this.sortDir.set('asc');
        this.schema.set(null);
        this.page.set({ rows: [], total: 0, source: 'server' });
      });
      void this.meta.getSchema(el, 'list').then((s) => {
        if (token !== this.schemaToken || this.element() !== el) {
          return;
        }
        this.schema.set(s);
        const defSort = s.object?.listDefaults?.sort;
        const refField = s.object?.refField || 'ref';
        if (defSort?.[0]) {
          this.sortField.set(defSort[0]);
          if (defSort[1] === 'desc' || defSort[1] === 'asc') {
            this.sortDir.set(defSort[1]);
          }
        } else if (refField !== 'ref') {
          this.sortField.set(refField);
        }
      });
    });

    effect(() => {
      const el = this.element();
      this.search();
      this.sortField();
      this.sortDir();
      this.pageIndex();
      this.pageSize();
      this.sync.dataVersion();
      this.connectivity.online();
      this.outbox.ops().length;
      if (!el) {
        return;
      }
      untracked(() => void this.load(el));
    });
  }

  private async load(element: string): Promise<void> {
    const token = ++this.reqToken;
    this.loading.set(true);
    try {
      const res = await this.data.list(element, {
        page: this.pageIndex(),
        limit: this.pageSize(),
        search: this.search(),
        sortField: this.sortField(),
        sortDir: this.sortDir(),
      });
      if (token === this.reqToken && this.element() === element) {
        this.page.set(res);
      }
    } finally {
      if (token === this.reqToken) {
        this.loading.set(false);
      }
    }
  }

  onSearch(value: string): void {
    if (this.searchTimer) {
      clearTimeout(this.searchTimer);
    }
    this.searchTimer = setTimeout(() => {
      this.pageIndex.set(0);
      this.search.set(value);
    }, 300);
  }

  onSortSelect(field: string): void {
    if (field === this.sortField()) {
      this.sortDir.update((d) => (d === 'asc' ? 'desc' : 'asc'));
    } else {
      this.sortField.set(field);
      this.sortDir.set('asc');
    }
    this.pageIndex.set(0);
  }

  onPage(e: PageEvent): void {
    this.pageSize.set(e.pageSize);
    this.pageIndex.set(e.pageIndex);
  }

  open(row: ListRow): void {
    void this.router.navigate(['/', this.element(), row.id]);
  }

  titleOf(row: ListRow): string {
    const titleFields = this.schema()?.object?.titleFields ?? [];
    if (titleFields.length) {
      const parts = titleFields.map((k) => row.data[k]).filter((v) => v !== null && v !== undefined && String(v).trim() !== '');
      if (parts.length) {
        return parts.map(String).join(' ');
      }
    }
    const ref = this.schema()?.object?.refField;
    if (ref && row.data[ref]) {
      return String(row.data[ref]);
    }
    return String(row.data['nom'] ?? row.data['label'] ?? row.data['ref'] ?? row.tmpRef ?? row.id);
  }

  subtitleOf(row: ListRow): string {
    if (row.tmpRef) {
      return row.tmpRef;
    }
    const titleFields = new Set(this.schema()?.object?.titleFields ?? []);
    const ref = this.schema()?.object?.refField;
    // Prefer a secondary title field, then ref when title used something else, then common codes.
    for (const key of titleFields) {
      if (key === ref) {
        continue;
      }
      const v = row.data[key];
      if (v !== null && v !== undefined && String(v).trim() !== '') {
        return String(v);
      }
    }
    if (ref && titleFields.size && !titleFields.has(ref) && row.data[ref]) {
      return String(row.data[ref]);
    }
    const code = row.data['code_client'];
    if (code !== null && code !== undefined && code !== '') {
      return isAutoCode('code_client', code) ? this.i18n.t('list.autoCode') : String(code);
    }
    for (const key of ['poste', 'email', 'label']) {
      if (row.data[key] && !titleFields.has(key)) {
        return String(row.data[key]);
      }
    }
    return '';
  }

  cardLines(row: ListRow): { icon: string; text: string }[] {
    const out: { icon: string; text: string }[] = [];
    const place = [row.data['zip'], row.data['town']].filter(Boolean).join(' ');
    if (place) {
      out.push({ icon: 'place', text: place });
    }
    if (row.data['phone'] || row.data['phone_mobile']) {
      out.push({ icon: 'call', text: String(row.data['phone_mobile'] || row.data['phone']) });
    }
    if (row.data['email']) {
      out.push({ icon: 'mail', text: String(row.data['email']) });
    }
    const skip = new Set([
      'nom',
      'lastname',
      'firstname',
      'name_alias',
      'code_client',
      'zip',
      'town',
      'phone',
      'phone_mobile',
      'email',
      'client',
      'poste',
      'fk_soc',
    ]);
    for (const f of this.sortFields().slice(0, 8)) {
      if (skip.has(f.key) || out.length >= 4) {
        continue;
      }
      const text = this.displayValue(row, f);
      if (!text) {
        continue;
      }
      out.push({ icon: this.iconFor(f), text });
    }
    return out;
  }

  private displayValue(row: ListRow, f: SchemaField): string {
    const v = row.data[f.key];
    if (isAutoCode(f.key, v)) {
      return this.i18n.t('list.autoCode');
    }
    if (v === null || v === undefined || v === '') {
      return '';
    }
    if (f.options?.length) {
      return f.options.find((o) => String(o.value) === String(v))?.label ?? String(v);
    }
    if (widgetOf(f) === 'checkbox') {
      return this.i18n.t(v ? 'common.yes' : 'common.no');
    }
    return String(v);
  }

  private iconFor(f: SchemaField): string {
    switch (widgetOf(f)) {
      case 'email':
        return 'mail';
      case 'phone':
        return 'call';
      case 'url':
        return 'link';
      case 'checkbox':
        return 'check_circle';
      default:
        return 'label';
    }
  }
}
