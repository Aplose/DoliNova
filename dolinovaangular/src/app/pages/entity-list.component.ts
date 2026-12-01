import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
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

  readonly element: string = this.route.snapshot.data['element'];

  readonly search = signal('');
  readonly sortField = signal(this.element === 'contact' ? 'lastname' : 'nom');
  readonly sortDir = signal<'asc' | 'desc'>('asc');
  readonly pageIndex = signal(0);
  readonly pageSize = signal(24);

  readonly schema = signal<Schema | null>(null);
  readonly page = signal<ListPage>({ rows: [], total: 0, source: 'server' });
  readonly loading = signal(false);

  readonly catalogObject = computed(() => this.meta.catalog()?.objects.find((o) => o.element === this.element));
  readonly title = computed(() => this.catalogObject()?.label ?? this.element);
  readonly avatarIcon = computed(() => this.catalogObject()?.icon || (this.element === 'contact' ? 'person' : 'groups'));

  /** Fields usable for sort / secondary card lines. */
  readonly sortFields = computed<SchemaField[]>(() => {
    const fields = (this.schema()?.fields ?? [])
      .filter((f) => f.visible !== false && !['textarea', 'html'].includes(widgetOf(f)))
      .sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
    return fields.length ? fields : [{ key: 'nom', type: 'varchar', label: 'Name', position: 0 }];
  });

  readonly canCreate = computed(() => {
    const r = this.gateway.whoamiData()?.rights?.[this.element];
    return r ? r['creer'] !== false : true;
  });

  private reqToken = 0;
  private searchTimer: ReturnType<typeof setTimeout> | null = null;

  constructor() {
    void this.meta.getSchema(this.element, 'list').then((s) => {
      this.schema.set(s);
      const defSort = s.object?.listDefaults?.sort;
      if (defSort?.[0] && this.sortField() === (this.element === 'contact' ? 'lastname' : 'nom')) {
        this.sortField.set(defSort[0]);
        if (defSort[1] === 'desc' || defSort[1] === 'asc') {
          this.sortDir.set(defSort[1]);
        }
      }
    });

    effect(() => {
      this.search();
      this.sortField();
      this.sortDir();
      this.pageIndex();
      this.pageSize();
      this.sync.dataVersion();
      this.connectivity.online();
      this.outbox.ops().length;
      untracked(() => void this.load());
    });
  }

  private async load(): Promise<void> {
    const token = ++this.reqToken;
    this.loading.set(true);
    try {
      const res = await this.data.list(this.element, {
        page: this.pageIndex(),
        limit: this.pageSize(),
        search: this.search(),
        sortField: this.sortField(),
        sortDir: this.sortDir(),
      });
      if (token === this.reqToken) {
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
    void this.router.navigate(['/', this.element, row.id]);
  }

  titleOf(row: ListRow): string {
    if (this.element === 'contact') {
      const name = [row.data['firstname'], row.data['lastname']].filter(Boolean).join(' ');
      if (name) {
        return name;
      }
    }
    return String(row.data['nom'] ?? row.data['label'] ?? row.tmpRef ?? row.id);
  }

  subtitleOf(row: ListRow): string {
    if (row.tmpRef) {
      return row.tmpRef;
    }
    if (this.element === 'contact') {
      return String(row.data['poste'] ?? '');
    }
    const code = row.data['code_client'];
    if (code !== null && code !== undefined && code !== '') {
      return isAutoCode('code_client', code) ? this.i18n.t('list.autoCode') : String(code);
    }
    const client = this.sortFields().find((f) => f.key === 'client');
    if (client) {
      return this.displayValue(row, client);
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
