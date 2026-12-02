import {
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  input,
  output,
  untracked,
} from '@angular/core';
import { FormControl, FormGroup, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Schema, SchemaField } from '../core/models';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';
import { HtmlEditorComponent } from './html-editor.component';
import { LinkAutocompleteComponent } from './link-autocomplete.component';
import { LinkMultiselectComponent } from './link-multiselect.component';
import { fieldIcon, groupFields, isAutoCode, widgetOf } from './schema-utils';

/**
 * Generic form driven by `meta.schema`: sections, `required`, and widgets
 * text / select / checkbox / email / phone / url / textarea / autocomplete / multiselect / html.
 */
@Component({
  selector: 'dn-entity-form',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    ReactiveFormsModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatCheckboxModule,
    MatButtonModule,
    MatIconModule,
    LinkAutocompleteComponent,
    LinkMultiselectComponent,
    HtmlEditorComponent,
    TranslatePipe,
  ],
  templateUrl: './entity-form.component.html',
  styleUrl: './entity-form.component.scss',
})
export class EntityFormComponent {
  readonly schema = input.required<Schema>();
  /** Initial values (object data). */
  readonly values = input<Record<string, any>>({});
  /** field → message coming from the server (VALIDATION_FAILED). */
  readonly serverErrors = input<Record<string, string>>({});
  readonly busy = input(false);
  readonly submitLabel = input('common.save');
  readonly showCancel = input(true);

  readonly submitted = output<Record<string, any>>();
  readonly cancelled = output<void>();

  private readonly i18n = inject(I18nService);

  readonly groups = computed(() => groupFields(this.schema()));

  /** Editable fields (readonly ones are displayed disabled and never submitted). */
  readonly form = computed(() => {
    const group = new FormGroup<Record<string, FormControl>>({});
    const vals = this.values();
    for (const f of this.schema().fields) {
      if (f.visible === false) {
        continue;
      }
      let initial = vals[f.key] ?? (f.default !== undefined ? f.default : widgetOf(f) === 'checkbox' ? false : null);
      if (widgetOf(f) === 'multiselect' || (widgetOf(f) === 'select' && f.multiple)) {
        if (!Array.isArray(initial)) {
          initial = initial == null || initial === '' ? [] : [initial];
        }
      }
      const validators = [];
      if (f.required && !isAutoCode(f.key, initial)) {
        validators.push(Validators.required);
      }
      if (widgetOf(f) === 'email') {
        validators.push(Validators.email);
      }
      const control = new FormControl(initial, { validators });
      if (f.readonly || isAutoCode(f.key, initial)) {
        control.disable({ emitEvent: false });
      }
      group.addControl(f.key, control);
    }
    return group;
  });

  constructor() {
    effect(() => {
      const errors = this.serverErrors();
      const form = this.form();
      untracked(() => {
        for (const [key, message] of Object.entries(errors)) {
          const c = form.controls[key];
          if (c) {
            c.setErrors({ ...(c.errors ?? {}), server: message });
            c.markAsTouched();
          }
        }
      });
    });
  }

  widget(f: SchemaField): string {
    return widgetOf(f);
  }

  icon(f: SchemaField): string | null {
    return fieldIcon(f);
  }

  autoCode(f: SchemaField): boolean {
    return isAutoCode(f.key, this.form().controls[f.key]?.value);
  }

  control(f: SchemaField): FormControl {
    return this.form().controls[f.key];
  }

  inputType(f: SchemaField): string {
    switch (widgetOf(f)) {
      case 'email':
        return 'email';
      case 'phone':
        return 'tel';
      case 'url':
        return 'url';
      case 'number':
        return 'number';
      case 'date':
        return 'date';
      default:
        return 'text';
    }
  }

  submit(): void {
    const form = this.form();
    form.markAllAsTouched();
    if (form.invalid) {
      return;
    }
    const out: Record<string, any> = {};
    for (const f of this.schema().fields) {
      const c = form.controls[f.key];
      if (!c) {
        continue;
      }
      if (c.disabled) {
        if (isAutoCode(f.key, c.value) && !f.readonly) {
          out[f.key] = c.value;
        }
        continue;
      }
      let v = c.value;
      if (v === '' || v === undefined) {
        v = null;
      }
      out[f.key] = v;
    }
    this.submitted.emit(out);
  }

  autoLabel(): string {
    return this.i18n.t('obj.autoCode');
  }
}
