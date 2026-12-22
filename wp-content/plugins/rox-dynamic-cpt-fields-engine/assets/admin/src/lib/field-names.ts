/**
 * Names (data keys) of meta fields and of Group / Repeater sub-fields.
 *
 * Saved values are stored under these names, so a saved name never follows
 * its label: renaming it would hide the values, and for a sub-field the next
 * post save would delete them.
 */

import { __, sprintf } from './i18n';
import type { MetaField } from '../hooks/usePostTypes';

function slugFromLabel(label: string): string {
  return label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
}

/** `base`, or `base_2`, `base_3`… when another field already has it. */
export function uniqueName(base: string, siblingNames: string[]): string {
  let name = base;
  for (let n = 2; siblingNames.includes(name); n++) name = `${base}_${n}`;
  return name;
}

/** Name for a top-level field, '' when the label has no a-z / 0-9. */
export function fieldNameFromLabel(label: string, siblingNames: string[]): string {
  const slug = slugFromLabel(label);
  return slug && uniqueName(slug, siblingNames);
}

/**
 * Name for a sub-field: valid, and not used by its siblings. A label with no
 * a-z / 0-9 (e.g. Bangla) gets sub_1, sub_2…
 */
export function subFieldNameFromLabel(label: string, siblingNames: string[]): string {
  if (!label.trim()) return '';

  const slug = slugFromLabel(label);
  if (slug) {
    return uniqueName(/^[0-9]/.test(slug) ? `sub_${slug}` : slug, siblingNames);
  }

  let n = 1;
  while (siblingNames.includes(`sub_${n}`)) n++;
  return `sub_${n}`;
}

/** The saved version of a field, matched by id. */
export function findSavedField(field: MetaField, saved: MetaField[] | undefined): MetaField | undefined {
  return saved?.find((s) => s.id === field.id);
}

/**
 * Name to use after a label edit. It follows the label only while it is
 * unsaved and was not typed by hand.
 */
export function nameAfterLabelChange(
  field: MetaField,
  savedName: string | undefined,
  nextLabel: string,
  toName: (label: string) => string
): string {
  if (savedName && field.name === savedName) return field.name;
  const isAuto = !field.name || field.name === toName(field.label || '');
  return isAuto ? toName(nextLabel) : field.name;
}

/** Layout markers are checked elsewhere, and an HTML block stores nothing: its label is optional. */
export function needsLabelAndName(field: MetaField): boolean {
  return field.object_type === 'field' && field.type !== 'html';
}

export interface SubFieldError {
  label?: string;
  name?: string;
}

/** What stops each sub-field of a Group / Repeater from keeping its data. */
export function getSubFieldErrors(field: MetaField): SubFieldError[] {
  if (!['group', 'repeater'].includes(field.type)) return [];

  const subFields = field.sub_fields ?? [];
  const seen = new Set<string>();

  return subFields.map((sub) => {
    // An HTML block stores nothing.
    if (sub.type === 'html') return {};

    const error: SubFieldError = {};
    const name = sub.name?.trim() ?? '';
    if (!sub.label?.trim()) error.label = __('Label is required', 'rox-dynamic-cpt-fields-engine');
    if (!name) {
      error.name = __('Name/ID is required', 'rox-dynamic-cpt-fields-engine');
    } else if (seen.has(name)) {
      error.name = __('Another sub-field already uses this Name/ID', 'rox-dynamic-cpt-fields-engine');
    }
    seen.add(name);
    return error;
  });
}

/** Whether an earlier field in the list already stores its value under this name. */
export function isRepeatedName(fields: MetaField[], index: number): boolean {
  const storesValue = (f: MetaField) => (f.object_type ?? 'field') === 'field' && f.type !== 'html' && !!f.name?.trim();
  return storesValue(fields[index]) && fields.slice(0, index).some((f) => storesValue(f) && f.name === fields[index].name);
}

/**
 * One line per repeated field name and per broken sub-field, for the save
 * message of a form. A missing main label / name is reported by the form.
 */
export function getFieldProblems(fields: MetaField[]): string[] {
  const repeated = fields
    .filter((_, index) => isRepeatedName(fields, index))
    .map((field) =>
      sprintf(
        /* translators: 1: field label, 2: field name */
        __('"%1$s": another field already uses the Name/ID "%2$s"', 'rox-dynamic-cpt-fields-engine'),
        field.label || field.name,
        field.name
      )
    );

  const subFields = fields.flatMap((field) =>
    (field.object_type ?? 'field') !== 'field'
      ? []
      : getSubFieldErrors(field).flatMap((error, index) => {
          const messages = [error.label, error.name].filter(Boolean);
          return messages.length === 0
            ? []
            : [
                sprintf(
                  /* translators: 1: field label, 2: sub-field number, 3: what is wrong */
                  __('"%1$s", sub-field #%2$d: %3$s', 'rox-dynamic-cpt-fields-engine'),
                  field.label || field.name,
                  index + 1,
                  messages.join(', ')
                ),
              ];
        })
  );

  return [...repeated, ...subFields];
}
