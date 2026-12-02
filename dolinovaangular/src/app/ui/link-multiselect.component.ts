import { ChangeDetectionStrategy, Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { MatAutocompleteModule } from '@angular/material/autocomplete';
import { MatChipsModule } from '@angular/material/chips';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { LinkOptionsService } from '../core/link-options.service';
import { SchemaField, SchemaOption } from '../core/models';
import { TranslatePipe } from '../i18n/i18n.service';

/**
 * Multi-value link field (categories, sales reps). Control holds `number[]` / `(string|number)[]`.
 */
@Component({
  selector: 'dn-link-multiselect',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    ReactiveFormsModule,
    MatAutocompleteModule,
    MatChipsModule,
    MatFormFieldModule,
    MatInputModule,
    MatIconModule,
    TranslatePipe,
  ],
  template: `
    <mat-form-field appearance="outline" class="full">
      <mat-label>{{ field().label }}</mat-label>
      <mat-icon matPrefix>sell</mat-icon>
      <mat-chip-grid #chipGrid [attr.aria-label]="field().label">
        @for (c of chips(); track c.value) {
          <mat-chip-row (removed)="remove(c.value)">
            {{ c.label }}
            <button matChipRemove type="button" [attr.aria-label]="'common.delete' | t">
              <mat-icon>cancel</mat-icon>
            </button>
          </mat-chip-row>
        }
      </mat-chip-grid>
      <input
        matInput
        type="text"
        [formControl]="text"
        [matChipInputFor]="chipGrid"
        [matAutocomplete]="auto"
        [placeholder]="'obj.autocompleteHint' | t"
        (input)="onType()"
      />
      <mat-autocomplete #auto="matAutocomplete" (optionSelected)="add($event.option.value); $event.option.deselect()">
        @for (o of filtered(); track o.value) {
          <mat-option [value]="o">{{ o.label }}</mat-option>
        }
      </mat-autocomplete>
      @if (control().hasError('server')) {
        <mat-error>{{ control().getError('server') }}</mat-error>
      } @else if (control().hasError('required')) {
        <mat-error>{{ 'common.required' | t }}</mat-error>
      }
    </mat-form-field>
  `,
  styles: `
    .full {
      width: 100%;
    }
  `,
})
export class LinkMultiselectComponent implements OnInit {
  readonly field = input.required<SchemaField>();
  readonly control = input.required<FormControl>();

  private readonly links = inject(LinkOptionsService);

  readonly text = new FormControl<string>('', { nonNullable: true });
  readonly options = signal<SchemaOption[]>([]);
  readonly chips = signal<SchemaOption[]>([]);
  readonly filtered = computed(() => {
    const selected = new Set(this.chips().map((c) => String(c.value)));
    return this.options().filter((o) => !selected.has(String(o.value)));
  });
  private timer: ReturnType<typeof setTimeout> | null = null;

  async ngOnInit(): Promise<void> {
    await this.load('');
    await this.syncChips();
  }

  onType(): void {
    if (this.timer) {
      clearTimeout(this.timer);
    }
    this.timer = setTimeout(() => void this.load(this.text.value), 250);
  }

  add(o: SchemaOption): void {
    const cur = this.normalize(this.control().value);
    if (cur.some((v) => String(v) === String(o.value))) {
      this.text.setValue('');
      return;
    }
    const next = [...cur, o.value];
    this.control().setValue(next);
    this.control().markAsDirty();
    this.chips.update((list) => [...list, o]);
    this.text.setValue('');
    void this.load('');
  }

  remove(value: string | number): void {
    const next = this.normalize(this.control().value).filter((v) => String(v) !== String(value));
    this.control().setValue(next);
    this.control().markAsDirty();
    this.chips.update((list) => list.filter((c) => String(c.value) !== String(value)));
  }

  private normalize(raw: unknown): (string | number)[] {
    if (Array.isArray(raw)) {
      return raw.filter((v) => v !== null && v !== undefined && v !== '');
    }
    if (raw === null || raw === undefined || raw === '') {
      return [];
    }
    return [raw as string | number];
  }

  private async syncChips(): Promise<void> {
    const f = this.field();
    const values = this.normalize(this.control().value);
    const chips: SchemaOption[] = [];
    for (const v of values) {
      const local = f.options?.find((o) => String(o.value) === String(v));
      if (local) {
        chips.push(local);
      } else if (f.linkElement) {
        chips.push({ value: v, label: await this.links.label(f.linkElement, v, f.linkFilter) });
      } else {
        chips.push({ value: v, label: String(v) });
      }
    }
    this.chips.set(chips);
  }

  private async load(term: string): Promise<void> {
    const f = this.field();
    if (f.options?.length) {
      const needle = term.toLowerCase();
      this.options.set(f.options.filter((o) => o.label.toLowerCase().includes(needle)).slice(0, 30));
    } else if (f.linkElement) {
      this.options.set(await this.links.search(f.linkElement, term, f.linkFilter));
    }
  }
}
