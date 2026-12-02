import { ChangeDetectionStrategy, Component, OnInit, inject, input, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { MatAutocompleteModule } from '@angular/material/autocomplete';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { LinkOptionsService } from '../core/link-options.service';
import { SchemaField, SchemaOption } from '../core/models';
import { TranslatePipe } from '../i18n/i18n.service';
import { fieldIcon } from './schema-utils';

/**
 * Single-value autocomplete (FK / dictionary). Control holds the **value** (id).
 */
@Component({
  selector: 'dn-link-autocomplete',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, MatAutocompleteModule, MatFormFieldModule, MatInputModule, MatIconModule, TranslatePipe],
  template: `
    <mat-form-field appearance="outline" class="full">
      <mat-label>{{ field().label }}</mat-label>
      @if (icon(); as ic) {
        <mat-icon matPrefix>{{ ic }}</mat-icon>
      }
      <input
        matInput
        type="text"
        [formControl]="text"
        [matAutocomplete]="auto"
        [placeholder]="'obj.autocompleteHint' | t"
        (input)="onType()"
        (blur)="onBlur()"
      />
      <mat-autocomplete #auto="matAutocomplete" (optionSelected)="select($event.option.value)">
        @for (o of options(); track o.value) {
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
export class LinkAutocompleteComponent implements OnInit {
  readonly field = input.required<SchemaField>();
  readonly control = input.required<FormControl>();

  private readonly links = inject(LinkOptionsService);

  readonly text = new FormControl<string>('', { nonNullable: true });
  readonly options = signal<SchemaOption[]>([]);
  readonly icon = () => fieldIcon(this.field());
  private timer: ReturnType<typeof setTimeout> | null = null;

  async ngOnInit(): Promise<void> {
    await this.load('');
    await this.syncText();
  }

  onType(): void {
    const term = this.text.value;
    if (term === '') {
      this.control().setValue(null);
      this.control().markAsDirty();
    }
    if (this.timer) {
      clearTimeout(this.timer);
    }
    this.timer = setTimeout(() => void this.load(term), 250);
  }

  select(o: SchemaOption): void {
    this.text.setValue(o.label);
    this.control().setValue(o.value);
    this.control().markAsDirty();
  }

  async onBlur(): Promise<void> {
    this.control().markAsTouched();
    const typed = this.text.value.trim();
    if (/^\d+$/.test(typed) && !this.options().some((o) => o.label === typed)) {
      this.control().setValue(Number(typed));
      this.control().markAsDirty();
    }
    await this.syncText();
  }

  private async syncText(): Promise<void> {
    const v = this.control().value;
    this.text.setValue(v === null || v === undefined || v === '' ? '' : await this.labelFor(v));
  }

  private async labelFor(value: unknown): Promise<string> {
    const f = this.field();
    const local = f.options?.find((o) => String(o.value) === String(value));
    if (local) {
      return local.label;
    }
    return f.linkElement ? this.links.label(f.linkElement, value, f.linkFilter) : String(value);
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
