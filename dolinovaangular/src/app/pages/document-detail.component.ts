import { ChangeDetectionStrategy, Component, computed, effect, inject, signal, untracked } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { MatAutocompleteModule } from '@angular/material/autocomplete';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatTableModule } from '@angular/material/table';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { ConnectivityService } from '../core/connectivity.service';
import { FileCacheService } from '../core/file-cache.service';
import { GatewayService } from '../core/gateway.service';
import { LinkOptionsService } from '../core/link-options.service';
import { MetaService } from '../core/meta.service';
import { Schema, SchemaOption } from '../core/models';
import { ObjectDataService } from '../core/object-data.service';
import { ObjectRefLink, objectCardCommands, resolveObjectRefs } from '../core/object-nav';
import { calculPriceTotal, sumDocumentTotals } from '../core/price-calc';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';
import { EntityFormComponent } from '../ui/entity-form.component';

export interface DocLine {
  id: number;
  fk_product: number;
  product_ref: string;
  product_label: string;
  desc: string;
  qty: number;
  subprice: number;
  tva_tx: number;
  remise_percent: number;
  total_ht: number;
  total_tva: number;
  total_ttc: number;
  product_type: number;
  rang: number;
}

interface LinesPayload {
  lines: DocLine[];
  totals: { total_ht: number; total_tva: number; total_ttc: number };
  object?: Record<string, unknown>;
}

/** Native commercial document screen: header form + product lines grid. */
@Component({
  selector: 'dn-document-detail',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatButtonModule,
    MatCardModule,
    MatIconModule,
    MatProgressBarModule,
    MatSnackBarModule,
    MatTableModule,
    MatFormFieldModule,
    MatInputModule,
    MatAutocompleteModule,
    TranslatePipe,
    EntityFormComponent,
  ],
  templateUrl: './document-detail.component.html',
  styleUrl: './document-detail.component.scss',
})
export class DocumentDetailComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly gateway = inject(GatewayService);
  private readonly meta = inject(MetaService);
  private readonly data = inject(ObjectDataService);
  private readonly links = inject(LinkOptionsService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);
  private readonly files = inject(FileCacheService);
  private readonly connectivity = inject(ConnectivityService);

  readonly totalsEstimated = signal(false);

  /** Reactive: document routes share DocumentDetailComponent across elements. */
  private readonly params = toSignal(this.route.paramMap, { initialValue: this.route.snapshot.paramMap });
  private readonly dataMap = toSignal(this.route.data, { initialValue: this.route.snapshot.data });
  readonly element = computed(
    () =>
      (this.dataMap()?.['element'] as string | undefined) ??
      this.params()?.get('element') ??
      '',
  );
  readonly isNew = computed(() => this.dataMap()?.['mode'] === 'new');

  readonly id = computed<number | null>(() => {
    if (this.isNew()) {
      return null;
    }
    const raw = this.params()?.get('id');
    if (!raw || !/^\d+$/.test(raw)) {
      return null;
    }
    return Number(raw);
  });

  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly header = signal<Record<string, any> | null>(null);
  /** Clickable third party on the document header. */
  readonly socRef = signal<ObjectRefLink | null>(null);
  readonly lines = signal<DocLine[]>([]);
  readonly totals = signal({ total_ht: 0, total_tva: 0, total_ttc: 0 });
  readonly cardSchema = signal<Schema | null>(null);
  readonly formSchema = signal<Schema | null>(null);
  readonly editingHeader = signal(false);
  readonly formValues = signal<Record<string, any>>({});
  readonly serverErrors = signal<Record<string, string>>({});

  readonly productText = signal('');
  readonly productOptions = signal<SchemaOption[]>([]);
  readonly draftProductId = signal<number | null>(null);
  readonly draftQty = signal(1);
  readonly draftPrice = signal(0);
  readonly draftVat = signal(20);
  readonly draftDesc = signal('');

  readonly columns = ['label', 'qty', 'subprice', 'tva_tx', 'total_ht', 'actions'];

  readonly title = computed(() => {
    if (this.isNew()) {
      const el = this.element();
      const label = this.meta.catalog()?.objects.find((o) => o.element === el)?.label ?? el;
      return this.i18n.t('obj.newTitle', { label });
    }
    const h = this.header();
    return String(h?.['ref'] ?? this.id() ?? '');
  });

  readonly status = computed(() => {
    const h = this.header();
    return h ? Number(h['fk_statut'] ?? h['status'] ?? 0) : 0;
  });

  readonly isDraft = computed(() => this.status() === 0);
  readonly canWrite = computed(() => {
    const r = this.gateway.whoamiData()?.rights?.[this.element()];
    return r ? r['creer'] !== false : true;
  });
  readonly convertTarget = computed(() => {
    if (this.element() === 'propal' && !this.isDraft()) {
      return 'commande';
    }
    if (this.element() === 'commande' && !this.isDraft()) {
      return 'facture';
    }
    return null;
  });
  readonly pdfUrl = signal<string | null>(null);

  private schemaToken = 0;

  constructor() {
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
        this.header.set(null);
        this.socRef.set(null);
        this.lines.set([]);
        this.totals.set({ total_ht: 0, total_tva: 0, total_ttc: 0 });
        this.editingHeader.set(isNew);
        this.serverErrors.set({});
        this.formValues.set({});
        this.pdfUrl.set(null);
        if (isNew) {
          this.loading.set(false);
        }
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
          const defaults: Record<string, any> = {};
          for (const f of s.fields) {
            if (f.default !== undefined && f.default !== null) {
              defaults[f.key] = f.default;
            }
          }
          this.formValues.set(defaults);
        }
      });
    });

    effect(() => {
      const el = this.element();
      const id = this.id();
      const isNew = this.isNew();
      if (!isNew && id != null && el) {
        untracked(() => void this.reload());
      }
    });
  }

  async reload(): Promise<void> {
    const id = this.id();
    const el = this.element();
    if (id == null || !el) {
      return;
    }
    this.loading.set(true);
    try {
      const env = await this.gateway.call<{ object: Record<string, any> }>({
        action: 'object.read',
        element: el,
        params: { id },
      });
      if (this.id() !== id || this.element() !== el) {
        return;
      }
      if (env.ok && env.data?.object) {
        this.header.set(env.data.object);
        this.formValues.set({ ...env.data.object });
        await this.refreshSocRef(env.data.object);
      }
      const linesEnv = await this.gateway.call<LinesPayload>({
        action: 'line.list',
        element: el,
        params: { id },
      });
      if (this.id() !== id || this.element() !== el) {
        return;
      }
      if (linesEnv.ok && linesEnv.data) {
        this.lines.set(linesEnv.data.lines ?? []);
        this.totals.set(linesEnv.data.totals ?? { total_ht: 0, total_tva: 0, total_ttc: 0 });
      }
    } finally {
      if (this.id() === id && this.element() === el) {
        this.loading.set(false);
      }
    }
  }

  /** Resolve the third-party label + deep-link for the document header. */
  private async refreshSocRef(object: Record<string, any> | null): Promise<void> {
    const socid = object?.['fk_soc'];
    if (socid === null || socid === undefined || socid === '' || socid === 0) {
      this.socRef.set(null);
      return;
    }
    const resolved = await resolveObjectRefs(this.links, 'societe', socid);
    this.socRef.set(resolved.refs[0] ?? null);
  }

  /** Deep-link commands for a product on a document line (or null). */
  productCommands(fkProduct: number | null | undefined): (string | number)[] | null {
    return objectCardCommands('product', fkProduct);
  }

  startEditHeader(): void {
    this.formValues.set({ ...(this.header() ?? {}) });
    this.serverErrors.set({});
    this.editingHeader.set(true);
  }

  cancelHeader(): void {
    if (this.isNew()) {
      void this.router.navigate(['/', this.element()]);
      return;
    }
    this.editingHeader.set(false);
    this.serverErrors.set({});
  }

  async saveHeader(values: Record<string, any>): Promise<void> {
    this.busy.set(true);
    this.serverErrors.set({});
    try {
      if (this.isNew()) {
        const env = await this.gateway.call<{ id: number; object: Record<string, any> }>({
          action: 'object.create',
          element: this.element(),
          params: { values },
        });
        if (!env.ok) {
          this.applyErrors(env.errors);
          return;
        }
        this.snack.open(this.i18n.t('obj.saved'), undefined, { duration: 2500 });
        await this.router.navigate(['/', this.element(), env.data!.id], { replaceUrl: true });
        return;
      }
      const id = this.id();
      if (id == null) {
        return;
      }
      const env = await this.gateway.call<{ object: Record<string, any> }>({
        action: 'object.update',
        element: this.element(),
        params: { id, values },
      });
      if (!env.ok) {
        this.applyErrors(env.errors);
        return;
      }
      const obj = env.data?.object ?? values;
      this.header.set(obj);
      await this.refreshSocRef(obj);
      this.editingHeader.set(false);
      this.snack.open(this.i18n.t('obj.saved'), undefined, { duration: 2500 });
    } finally {
      this.busy.set(false);
    }
  }

  onProductType(term: string): void {
    this.productText.set(term);
    void this.links.search('product', term).then((opts) => this.productOptions.set(opts));
  }

  selectProduct(opt: SchemaOption): void {
    this.draftProductId.set(Number(opt.value));
    this.productText.set(opt.label);
    void this.data.getOrFetch('product', Number(opt.value)).then((rec) => {
      if (!rec) {
        return;
      }
      this.draftPrice.set(Number(rec.data['price'] ?? 0));
      this.draftVat.set(Number(rec.data['tva_tx'] ?? 20));
      this.draftDesc.set(String(rec.data['label'] ?? opt.label));
    });
  }

  async addLine(): Promise<void> {
    const id = this.id();
    if (id == null || !this.isDraft()) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<LinesPayload>({
        action: 'line.add',
        element: this.element(),
        params: {
          id,
          line: {
            fk_product: this.draftProductId() ?? 0,
            qty: this.draftQty(),
            subprice: this.draftPrice(),
            tva_tx: this.draftVat(),
            desc: this.draftDesc(),
          },
        },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.applyLines(env.data!);
      this.draftProductId.set(null);
      this.productText.set('');
      this.draftQty.set(1);
      this.draftPrice.set(0);
      this.draftDesc.set('');
    } finally {
      this.busy.set(false);
    }
  }

  async removeLine(line: DocLine): Promise<void> {
    const id = this.id();
    if (id == null || !this.isDraft()) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<LinesPayload>({
        action: 'line.delete',
        element: this.element(),
        params: { id, lineId: line.id },
      });
      if (env.ok && env.data) {
        this.applyLines(env.data);
      }
    } finally {
      this.busy.set(false);
    }
  }

  formatMoney(n: number): string {
    return new Intl.NumberFormat(this.i18n.locale(), { style: 'currency', currency: 'EUR' }).format(n || 0);
  }

  async validate(): Promise<void> {
    const id = this.id();
    if (id == null) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<{ object: Record<string, any> }>({
        action: 'workflow.validate',
        element: this.element(),
        params: { id },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      if (env.data?.object) {
        this.header.set(env.data.object);
        await this.refreshSocRef(env.data.object);
      }
      this.snack.open(this.i18n.t('doc.validated'), undefined, { duration: 2500 });
    } finally {
      this.busy.set(false);
    }
  }

  async convert(): Promise<void> {
    const id = this.id();
    const target = this.convertTarget();
    if (id == null || !target) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<{ id: number; element: string }>({
        action: 'workflow.convert',
        element: this.element(),
        params: { id, target },
      });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      await this.router.navigate(['/', env.data.element, env.data.id]);
    } finally {
      this.busy.set(false);
    }
  }

  async buildPdf(): Promise<void> {
    const id = this.id();
    if (id == null) {
      return;
    }
    this.busy.set(true);
    try {
      // OFF-05: serve cached PDF when offline.
      if (!this.connectivity.online()) {
        const cached = await this.files.getBlobUrl(this.element(), id, 'document.pdf');
        if (cached) {
          this.pdfUrl.set(cached);
          window.open(cached, '_blank');
          return;
        }
        this.snack.open(this.i18n.t('doc.pdfOfflineMissing'), undefined, { duration: 4000 });
        return;
      }
      const env = await this.gateway.call<{ url?: string; contentBase64?: string; mime?: string; filename?: string }>({
        action: 'workflow.builddoc',
        element: this.element(),
        params: { id },
      });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      if (env.data.contentBase64) {
        const blob = this.b64toBlob(env.data.contentBase64, env.data.mime || 'application/pdf');
        await this.files.putBlob(this.element(), id, 'document.pdf', blob, env.data.mime || 'application/pdf');
        const url = URL.createObjectURL(blob);
        this.pdfUrl.set(url);
        window.open(url, '_blank');
      } else if (env.data.url) {
        this.pdfUrl.set(env.data.url);
        window.open(env.data.url, '_blank');
      }
    } finally {
      this.busy.set(false);
    }
  }

  async sendMail(): Promise<void> {
    const id = this.id();
    if (id == null) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<{ sent: boolean; to: string }>({
        action: 'workflow.sendmail',
        element: this.element(),
        params: { id },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.snack.open(this.i18n.t('doc.mailSent', { to: env.data?.to ?? '' }), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }

  async addPayment(): Promise<void> {
    const id = this.id();
    if (id == null) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<{ object: Record<string, any>; paye: number }>({
        action: 'workflow.addPayment',
        element: this.element(),
        params: { id },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      if (env.data?.object) {
        this.header.set(env.data.object);
        await this.refreshSocRef(env.data.object);
      }
      this.snack.open(this.i18n.t('doc.paymentDone'), undefined, { duration: 2500 });
    } finally {
      this.busy.set(false);
    }
  }

  private b64toBlob(b64: string, mime: string): Blob {
    const bin = atob(b64);
    const len = bin.length;
    const bytes = new Uint8Array(len);
    for (let i = 0; i < len; i++) {
      bytes[i] = bin.charCodeAt(i);
    }
    return new Blob([bytes], { type: mime });
  }

  private applyLines(data: LinesPayload): void {
    const lines = data.lines ?? [];
    this.lines.set(lines);
    if (data.totals && (data.totals.total_ht || data.totals.total_ttc || lines.length === 0)) {
      this.totals.set(data.totals);
      this.totalsEstimated.set(false);
    } else {
      // OFF-24: local estimate when server totals are missing (offline draft edits).
      const computed = sumDocumentTotals(
        lines.map((l) =>
          calculPriceTotal({
            qty: l.qty,
            subprice: l.subprice,
            tvaTx: l.tva_tx,
            remisePercent: l.remise_percent,
            productType: l.product_type,
          }),
        ),
      );
      this.totals.set({
        total_ht: computed.total_ht,
        total_tva: computed.total_tva,
        total_ttc: computed.total_ttc,
      });
      this.totalsEstimated.set(true);
    }
    if (data.object) {
      this.header.set(data.object);
      void this.refreshSocRef(data.object);
    }
  }

  private applyErrors(errors: { field?: string | null; message: string }[] | undefined): void {
    const map: Record<string, string> = {};
    for (const e of errors ?? []) {
      if (e.field) {
        map[e.field] = e.message;
      }
    }
    this.serverErrors.set(map);
    this.snack.open(errors?.[0]?.message || this.i18n.t('obj.formErrors'), undefined, { duration: 4000 });
  }
}
