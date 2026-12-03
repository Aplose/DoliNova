import {
  AfterViewInit,
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  OnDestroy,
  forwardRef,
  input,
  viewChild,
} from '@angular/core';
import { ControlValueAccessor, NG_VALUE_ACCESSOR } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { Editor } from '@tiptap/core';
import Link from '@tiptap/extension-link';
import Underline from '@tiptap/extension-underline';
import StarterKit from '@tiptap/starter-kit';

/**
 * TipTap WYSIWYG for Dolibarr `html` fields (notes / extrafields). Stores HTML.
 */
@Component({
  selector: 'dn-html-editor',
  changeDetection: ChangeDetectionStrategy.OnPush,
  providers: [
    {
      provide: NG_VALUE_ACCESSOR,
      useExisting: forwardRef(() => HtmlEditorComponent),
      multi: true,
    },
  ],
  imports: [MatButtonModule, MatButtonToggleModule, MatIconModule, MatFormFieldModule],
  template: `
    <div class="dn-html" [class.disabled]="disabled">
      <div class="dn-html-label">{{ label() }}</div>
      <div class="dn-html-toolbar" role="toolbar">
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('toggleBold')" [class.on]="is('bold')" [attr.aria-label]="'Bold'">
          <mat-icon>format_bold</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('toggleItalic')" [class.on]="is('italic')">
          <mat-icon>format_italic</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('toggleUnderline')" [class.on]="is('underline')">
          <mat-icon>format_underlined</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('toggleBulletList')" [class.on]="is('bulletList')">
          <mat-icon>format_list_bulleted</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('toggleOrderedList')" [class.on]="is('orderedList')">
          <mat-icon>format_list_numbered</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="heading()" [class.on]="is('heading', { level: 2 })">
          <mat-icon>title</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="setLink()" [class.on]="is('link')">
          <mat-icon>link</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('undo')">
          <mat-icon>undo</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('redo')">
          <mat-icon>redo</mat-icon>
        </button>
        <button mat-icon-button type="button" [disabled]="disabled" (click)="cmd('clearNodes'); cmd('unsetAllMarks')">
          <mat-icon>format_clear</mat-icon>
        </button>
      </div>
      <div class="dn-html-surface" #host></div>
    </div>
  `,
  styles: `
    .dn-html {
      grid-column: 1 / -1;
      border: 1px solid var(--mat-sys-outline-variant);
      border-radius: 12px;
      background: var(--mat-sys-surface-container-lowest);
      overflow: hidden;
      margin-bottom: 8px;
    }
    .dn-html.disabled {
      opacity: 0.65;
      pointer-events: none;
    }
    .dn-html-label {
      font: var(--mat-sys-body-small);
      color: var(--mat-sys-on-surface-variant);
      padding: 10px 12px 0;
    }
    .dn-html-toolbar {
      display: flex;
      flex-wrap: wrap;
      gap: 2px;
      padding: 4px 6px;
      border-bottom: 1px solid var(--mat-sys-outline-variant);
      background: var(--mat-sys-surface-container);
    }
    .dn-html-toolbar button.on {
      background: color-mix(in srgb, var(--mat-sys-primary) 16%, transparent);
      color: var(--mat-sys-primary);
    }
    .dn-html-surface {
      min-height: 140px;
      padding: 12px 14px;
    }
    .dn-html-surface :global(.tiptap),
    .dn-html-surface .ProseMirror {
      outline: none;
      min-height: 120px;
      font: var(--mat-sys-body-medium);
      color: var(--mat-sys-on-surface);
      line-height: 1.5;
    }
    .dn-html-surface .ProseMirror p {
      margin: 0 0 0.6em;
    }
    .dn-html-surface .ProseMirror ul,
    .dn-html-surface .ProseMirror ol {
      padding-left: 1.4em;
    }
  `,
})
export class HtmlEditorComponent implements ControlValueAccessor, AfterViewInit, OnDestroy {
  readonly label = input('');
  private readonly host = viewChild.required<ElementRef<HTMLDivElement>>('host');

  private editor: Editor | null = null;
  private pending: string | null = null;
  disabled = false;
  private onChange: (v: string) => void = () => undefined;
  private onTouched: () => void = () => undefined;

  ngAfterViewInit(): void {
    this.editor = new Editor({
      element: this.host().nativeElement,
      extensions: [
        StarterKit,
        Underline,
        Link.configure({ openOnClick: false, HTMLAttributes: { rel: 'noopener noreferrer', target: '_blank' } }),
      ],
      content: this.pending ?? '',
      editable: !this.disabled,
      onUpdate: ({ editor }) => {
        const html = editor.isEmpty ? '' : editor.getHTML();
        this.onChange(html);
      },
      onBlur: () => this.onTouched(),
    });
    this.pending = null;
  }

  ngOnDestroy(): void {
    this.editor?.destroy();
    this.editor = null;
  }

  writeValue(value: unknown): void {
    const html = value == null ? '' : String(value);
    if (!this.editor) {
      this.pending = html;
      return;
    }
    const cur = this.editor.isEmpty ? '' : this.editor.getHTML();
    if (cur !== html) {
      this.editor.commands.setContent(html || '', { emitUpdate: false });
    }
  }

  registerOnChange(fn: (v: string) => void): void {
    this.onChange = fn;
  }

  registerOnTouched(fn: () => void): void {
    this.onTouched = fn;
  }

  setDisabledState(isDisabled: boolean): void {
    this.disabled = isDisabled;
    this.editor?.setEditable(!isDisabled);
  }

  cmd(name: string): void {
    const chain = this.editor?.chain().focus() as any;
    if (!chain || typeof chain[name] !== 'function') {
      return;
    }
    chain[name]().run();
  }

  heading(): void {
    this.editor?.chain().focus().toggleHeading({ level: 2 }).run();
  }

  setLink(): void {
    if (!this.editor) {
      return;
    }
    const prev = this.editor.getAttributes('link')['href'] as string | undefined;
    const url = window.prompt('URL', prev || 'https://');
    if (url === null) {
      return;
    }
    if (url === '') {
      this.editor.chain().focus().extendMarkRange('link').unsetLink().run();
      return;
    }
    this.editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
  }

  is(name: string, attrs?: Record<string, unknown>): boolean {
    return !!this.editor?.isActive(name, attrs);
  }
}
