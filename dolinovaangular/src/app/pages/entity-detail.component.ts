import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  signal,
  untracked,
} from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSnackBar } from '@angular/material/snack-bar';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ConnectivityService } from '../core/connectivity.service';
import { StoredObject } from '../core/db';
import { GatewayService } from '../core/gateway.service';
import { LinkOptionsService } from '../core/link-options.service';
import { MetaService } from '../core/meta.service';
import { Schema } from '../core/models';
import { ObjectDataService } from '../core/object-data.service';
import { contactHref, contactHrefKindOf } from '../core/contact-href';
import { ObjectRefLink, resolveObjectRefs } from '../core/object-nav';
import { OutboxService } from '../core/outbox.service';
import { SyncService } from '../core/sync.service';
import { isLocalId } from '../core/util';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';
import { ConfirmDialogComponent } from '../ui/confirm-dialog.component';
import { EntityFormComponent } from '../ui/entity-form.component';
import { RelatedContactsComponent } from '../ui/related-contacts.component';
import { groupFields, isAutoCode, widgetOf } from '../ui/schema-utils';

interface ViewRow {
  label: string;
  value: string;
  wide: boolean;
  html?: boolean;
  /** Navigable object refs (tiers, contact, user, product…) rendered as router links. */
  refs?: ObjectRefLink[];
  /** External contact link (mailto: / tel: / https://). */
  href?: string;
  /** Open href in a new tab (urls only). */
  hrefBlank?: boolean;
}
interface ViewSection {
  key: string;
  label: string;
  icon: string;
  rows: ViewRow[];
}

/** Card + edit form + creation form (route data: `mode: 'view' | 'new'`). */
@Component({
  selector: 'dn-entity-detail',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    RouterLink,
    MatButtonModule,
    MatCardModule,
    MatIconModule,
    MatProgressBarModule,
    EntityFormComponent,
    RelatedContactsComponent,
    TranslatePipe,
  ],
  templateUrl: './entity-detail.component.html',
  styleUrl: './entity-detail.component.scss',
})
export class EntityDetailComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly meta = inject(MetaService);
  private readonly data = inject(ObjectDataService);
  private readonly outbox = inject(OutboxService);
  private readonly sync = inject(SyncService);
  private readonly links = inject(LinkOptionsService);
  private readonly connectivity = inject(ConnectivityService);
  private readonly gateway = inject(GatewayService);
  private readonly dialog = inject(MatDialog);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  /** Reactive: `:element/:id` reuses this component across societe ↔ product ↔ contact. */
  private readonly params = toSignal(this.route.paramMap, { initialValue: this.route.snapshot.paramMap });
  private readonly dataMap = toSignal(this.route.data, { initialValue: this.route.snapshot.data });
  readonly element = computed(
    () =>
      (this.dataMap()?.['element'] as string | undefined) ??
      this.params()?.get('element') ??
      '',
  );
  readonly isNew = computed(() => this.dataMap()?.['mode'] === 'new');

  readonly id = computed<string | number | null>(() => {
    if (this.isNew()) {
      return null;
    }
    const raw = this.params()?.get('id');
    if (raw == null) {
      return null;
    }
    return /^\d+$/.test(raw) ? Number(raw) : raw;
  });

  readonly record = signal<StoredObject | null | undefined>(undefined); // undefined = loading
  readonly cardSchema = signal<Schema | null>(null);
  readonly formSchema = signal<Schema | null>(null);
  readonly viewSections = signal<ViewSection[]>([]);
  readonly editing = signal(false);
  readonly busy = signal(false);
  readonly serverErrors = signal<Record<string, string>>({});
  /** Values frozen when the form opens (so background refreshes never reset user edits). */
  readonly formValues = signal<Record<string, any>>({});

  readonly title = computed(() => {
    const rec = this.record();
    if (this.isNew()) {
      const label = this.meta.catalog()?.objects.find((o) => o.element === this.element())?.label ?? this.element();
      return this.i18n.t('obj.newTitle', { label });
    }
    const titleFields = this.cardSchema()?.object?.titleFields ?? this.formSchema()?.object?.titleFields ?? [];
    if (titleFields.length && rec) {
      const parts = titleFields.map((k) => rec.data[k]).filter((v) => v !== null && v !== undefined && String(v).trim() !== '');
      if (parts.length) {
        return parts.map(String).join(' ');
      }
    }
    const ref = this.cardSchema()?.object?.refField ?? this.formSchema()?.object?.refField;
    if (ref && rec?.data[ref]) {
      return String(rec.data[ref]);
    }
    return String(rec?.data['nom'] ?? rec?.data['label'] ?? rec?.data['ref'] ?? rec?.tmpRef ?? this.id() ?? '');
  });

  readonly subtitle = computed(() => {
    const rec = this.record();
    if (!rec) {
      return '';
    }
    if (rec.tmpRef) {
      return rec.tmpRef;
    }
    const titleFields = new Set(this.cardSchema()?.object?.titleFields ?? this.formSchema()?.object?.titleFields ?? []);
    const ref = this.cardSchema()?.object?.refField ?? this.formSchema()?.object?.refField;
    for (const key of titleFields) {
      if (key === ref) {
        continue;
      }
      const v = rec.data[key];
      if (v !== null && v !== undefined && String(v).trim() !== '') {
        return String(v);
      }
    }
    if (ref && titleFields.size && !titleFields.has(ref) && rec.data[ref]) {
      return String(rec.data[ref]);
    }
    const code = rec.data['code_client'];
    if (code !== null && code !== undefined && code !== '') {
      return isAutoCode('code_client', code) ? this.i18n.t('obj.autoCode') : String(code);
    }
    return String(rec.data['poste'] ?? rec.data['email'] ?? '');
  });

  /** Show linked contacts/addresses on a third-party card. */
  readonly showRelatedContacts = computed(() => this.element() === 'societe' && !this.isNew() && !this.editing());

  readonly canWrite = computed(() => {
    const r = this.gateway.whoamiData()?.rights?.[this.element()];
    return r ? r['creer'] !== false : true;
  });
  readonly canDelete = computed(() => {
    const r = this.gateway.whoamiData()?.rights?.[this.element()];
    return r ? r['supprimer'] !== false : true;
  });

  /** Operations of this object in error/conflict, shown as an alert with a link to the sync center. */
  readonly problems = computed(() => {
    const rec = this.record();
    if (!rec) {
      return [];
    }
    const el = this.element();
    return this.outbox
      .ops()
      .filter(
        (o) =>
          o.element === el &&
          (o.status === 'error' || o.status === 'conflict') &&
          (o.params['id'] === rec.id || o.localId === rec.id),
      );
  });

  private schemaToken = 0;

  constructor() {
    // Reload schemas when element / mode changes (component instance may be reused).
    effect(() => {
      const el = this.element();
      const isNew = this.isNew();
      if (!el) {
        return;
      }
      const token = ++this.schemaToken;
      untracked(() => {
        this.cardSchema.set(null);
        this.formSchema.set(null);
        this.record.set(isNew ? null : undefined);
        this.editing.set(false);
        this.viewSections.set([]);
        this.serverErrors.set({});
        this.formValues.set({});
      });
      void this.meta.getSchema(el, isNew ? 'create' : 'card').then((s) => {
        if (token === this.schemaToken && this.element() === el) {
          this.cardSchema.set(s);
        }
      });
      void this.meta.getSchema(el, isNew ? 'create' : 'edit').then((s) => {
        if (token !== this.schemaToken || this.element() !== el) {
          return;
        }
        this.formSchema.set(s);
        if (isNew) {
          this.openCreateForm(s);
        }
      });
    });

    // (Re)load the object when the route id / element changes — including the localId → id URL rewrite.
    effect(() => {
      const el = this.element();
      const id = this.id();
      const isNew = this.isNew();
      this.sync.dataVersion();
      this.outbox.ops().length;
      if (!isNew && id !== null && el) {
        untracked(() => void this.load(el, id));
      }
    });

    // Rebuild the read-only sections when data or schema change.
    effect(() => {
      const rec = this.record();
      const schema = this.cardSchema() ?? this.formSchema();
      if (rec && schema) {
        untracked(() => void this.buildView(rec, schema));
      }
    });

    effect(() => {
      if (this.route.snapshot.queryParamMap.get('edit') && this.record() && this.formSchema() && !this.editing()) {
        untracked(() => this.startEdit());
      }
    });
  }

  private async load(element: string, id: string | number): Promise<void> {
    let rec = await this.data.getOrFetch(element, id);
    if (!rec && isLocalId(id)) {
      // The temporary id was just replaced by the definitive one: follow it.
      const resolved = await this.data.resolveLocalId(id);
      if (resolved !== undefined) {
        await this.router.navigate(['/', element, resolved], { replaceUrl: true });
        return;
      }
    }
    if (this.id() !== id || this.element() !== element) {
      return; // route changed meanwhile
    }
    this.record.set(rec ?? null);
    if (rec && !rec.dirty && !isLocalId(id) && this.connectivity.online() && !this.editing()) {
      // Stale-while-revalidate: show the local copy now, then refresh from the server.
      rec = await this.sync.refreshObject(element, id, true);
      if (rec && this.id() === id && this.element() === element) {
        this.record.set(rec);
      }
    }
  }

  private async buildView(rec: StoredObject, schema: Schema): Promise<void> {
    const sections: ViewSection[] = [];
    for (const g of groupFields(schema)) {
      const rows: ViewRow[] = [];
      for (const f of g.fields) {
        const raw = rec.data[f.key];
        const w = widgetOf(f);
        let value = '';
        let html = false;
        let refs: ObjectRefLink[] = [];
        let href: string | undefined;
        let hrefBlank = false;
        if (isAutoCode(f.key, raw)) {
          value = this.i18n.t('obj.autoCode');
        } else if (raw === null || raw === undefined || raw === '' || (Array.isArray(raw) && raw.length === 0)) {
          value = '';
        } else if (w === 'html') {
          value = String(raw);
          html = true;
        } else if (Array.isArray(raw) && f.options?.length) {
          value = raw
            .map((v) => f.options!.find((o) => String(o.value) === String(v))?.label ?? String(v))
            .join(', ');
        } else if (f.linkElement && (Array.isArray(raw) || w === 'autocomplete' || w === 'multiselect' || f.type === 'link')) {
          const resolved = await resolveObjectRefs(this.links, f.linkElement, raw, f.linkFilter);
          value = resolved.value;
          refs = resolved.refs;
        } else if (f.options?.length) {
          if (Array.isArray(raw)) {
            value = raw
              .map((v) => f.options!.find((o) => String(o.value) === String(v))?.label ?? String(v))
              .join(', ');
          } else {
            value = f.options.find((o) => String(o.value) === String(raw))?.label ?? String(raw);
          }
        } else if (w === 'checkbox') {
          value = this.i18n.t(raw ? 'common.yes' : 'common.no');
        } else {
          value = String(raw);
          const kind = contactHrefKindOf(w, f.type, f.key);
          if (kind) {
            const h = contactHref(kind, raw);
            if (h) {
              href = h;
              hrefBlank = kind === 'url';
            }
          }
        }
        rows.push({
          label: f.label,
          value,
          wide: w === 'textarea' || w === 'html' || html,
          html,
          refs: refs.length ? refs : undefined,
          href,
          hrefBlank,
        });
      }
      sections.push({ key: g.key, label: g.label, icon: g.icon, rows });
    }
    this.viewSections.set(sections);
  }

  startEdit(): void {
    const rec = this.record();
    if (!rec) {
      return;
    }
    this.serverErrors.set({});
    this.formValues.set({ ...rec.data });
    this.editing.set(true);
  }

  private openCreateForm(schema: Schema): void {
    const values: Record<string, any> = {};
    if (schema.fields.some((f) => f.key === 'code_client')) {
      values['code_client'] = 'auto';
    }
    // Prefill third-party link when creating a contact from a tiers card (?socid=)
    const socid = this.route.snapshot.queryParamMap.get('socid');
    if (socid && schema.fields.some((f) => f.key === 'fk_soc')) {
      values['fk_soc'] = /^\d+$/.test(socid) ? Number(socid) : socid;
    }
    this.formValues.set(values);
    this.editing.set(true);
  }

  cancel(): void {
    if (this.isNew()) {
      void this.router.navigate(['/', this.element()]);
    } else {
      this.editing.set(false);
    }
  }

  async save(values: Record<string, any>): Promise<void> {
    const el = this.element();
    this.busy.set(true);
    try {
      if (this.isNew()) {
        const rec = await this.outbox.create(el, values);
        this.notify();
        await this.router.navigate(['/', el, rec.id], { replaceUrl: true });
      } else {
        await this.outbox.update(el, this.id()!, values);
        this.notify();
        this.editing.set(false);
        this.record.set(await this.data.get(el, this.id()!));
      }
    } finally {
      this.busy.set(false);
    }
  }

  private notify(): void {
    this.snack.open(this.i18n.t(this.connectivity.online() ? 'obj.saved' : 'obj.savedOffline'), undefined, {
      duration: 3000,
    });
  }

  async remove(): Promise<void> {
    const rec = this.record();
    if (!rec) {
      return;
    }
    const el = this.element();
    const ok = await new Promise<boolean>((resolve) => {
      this.dialog
        .open(ConfirmDialogComponent, {
          data: { message: this.i18n.t('obj.deleteConfirm', { name: this.title() }), confirmLabel: 'common.delete' },
        })
        .afterClosed()
        .subscribe((r) => resolve(!!r));
    });
    if (!ok) {
      return;
    }
    await this.outbox.remove(el, rec.id);
    this.snack.open(this.i18n.t('obj.deleted'), undefined, { duration: 3000 });
    await this.router.navigate(['/', el], { replaceUrl: true });
  }
}
