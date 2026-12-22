/**
 * Pro Features List
 *
 * Centralized list of all Pro-only features for consistent checking
 * across the application.
 *
 * @package DynamicCPTFieldsEngine
 */

import { __, sprintf } from './i18n';

/**
 * Pro-only field types
 */
export const PRO_FIELD_TYPES = [
  'group',
  'repeater',
  'gallery',
  'icon',
  'relationship',
  'taxonomy',
  'user',
  'tab',
  'accordion',
  'endpoint',
  'html',
] as const;

/**
 * Pro-only modules
 */
export const PRO_MODULES = [
  'query_builder',
  'listings',
  'relations',
  'visibility',
  'admin_columns',
  'admin_filters',
  'ai_assistant',
] as const;

/**
 * Pro-only field/form settings
 */
export const PRO_SETTINGS = [
  'conditional_logic',
  'regex_validation',
  'quick_edit',
  'revisions',
] as const;

/**
 * Pro-only location rules
 */
export const PRO_LOCATION_RULES = [
  'page_template',
  'post_parent',
  'post_author',
  'post_format',
  'post_taxonomy_term',
  'user_capability',
  'or_groups',
] as const;

/**
 * Type definitions
 */
export type ProFieldType = (typeof PRO_FIELD_TYPES)[number];
export type ProModule = (typeof PRO_MODULES)[number];
export type ProSetting = (typeof PRO_SETTINGS)[number];
export type ProLocationRule = (typeof PRO_LOCATION_RULES)[number];

export type FeatureCategory = 'field_type' | 'module' | 'setting' | 'location_rule';

/**
 * Pro features object structure (matches PHP)
 */
export interface ProFeaturesConfig {
  field_types: string[];
  modules: string[];
  settings: string[];
  location_rules: string[];
}

/**
 * Default Pro features (fallback if not provided by server)
 */
export const DEFAULT_PRO_FEATURES: ProFeaturesConfig = {
  field_types: [...PRO_FIELD_TYPES],
  modules: [...PRO_MODULES],
  settings: [...PRO_SETTINGS],
  location_rules: [...PRO_LOCATION_RULES],
};

/**
 * Feature descriptions for the upgrade modal. A function, so the strings
 * are translated when asked for (after the locale data has loaded).
 */
const proFeatureDescriptions = (): Record<string, string> => ({
  // Field types (Pro)
  group: __('Nested fields grouped as a single object', 'rox-dynamic-cpt-fields-engine'),
  repeater: __('Repeatable rows of fields', 'rox-dynamic-cpt-fields-engine'),
  gallery: __('Multiple image gallery picker', 'rox-dynamic-cpt-fields-engine'),
  icon: __('Pick an icon or upload your own', 'rox-dynamic-cpt-fields-engine'),
  relationship: __('Link posts together dynamically', 'rox-dynamic-cpt-fields-engine'),
  taxonomy: __('Advanced term picker', 'rox-dynamic-cpt-fields-engine'),
  user: __('User selection field', 'rox-dynamic-cpt-fields-engine'),
  tab: __('Group fields under tabs', 'rox-dynamic-cpt-fields-engine'),
  accordion: __('Collapsible field sections', 'rox-dynamic-cpt-fields-engine'),
  endpoint: __('Close Tab/Accordion groups', 'rox-dynamic-cpt-fields-engine'),
  html: __('Custom HTML content display', 'rox-dynamic-cpt-fields-engine'),

  // Modules
  query_builder: __('Build advanced WP_Query with visual interface', 'rox-dynamic-cpt-fields-engine'),
  listings: __('Create dynamic listing templates', 'rox-dynamic-cpt-fields-engine'),
  relations: __('Define one-to-one, one-to-many, and many-to-many relationships', 'rox-dynamic-cpt-fields-engine'),
  visibility: __('Show/hide content based on conditions', 'rox-dynamic-cpt-fields-engine'),
  admin_columns: __('Customize admin list columns', 'rox-dynamic-cpt-fields-engine'),
  admin_filters: __('Add custom filters to admin lists', 'rox-dynamic-cpt-fields-engine'),
  ai_assistant: __('AI-powered schema generation', 'rox-dynamic-cpt-fields-engine'),

  // Settings
  conditional_logic: __('Show/hide fields based on other field values', 'rox-dynamic-cpt-fields-engine'),
  regex_validation: __('Custom regex patterns for validation', 'rox-dynamic-cpt-fields-engine'),
  quick_edit: __('Enable fields in Quick Edit', 'rox-dynamic-cpt-fields-engine'),
  revisions: __('Track field value revisions', 'rox-dynamic-cpt-fields-engine'),

  // Location rules
  page_template: __('Target specific page templates', 'rox-dynamic-cpt-fields-engine'),
  post_parent: __('Target child/parent pages', 'rox-dynamic-cpt-fields-engine'),
  post_author: __('Target by post author', 'rox-dynamic-cpt-fields-engine'),
  post_format: __('Target by post format', 'rox-dynamic-cpt-fields-engine'),
  post_taxonomy_term: __('Target posts with specific terms', 'rox-dynamic-cpt-fields-engine'),
  user_capability: __('Target by user capability', 'rox-dynamic-cpt-fields-engine'),
  or_groups: __('Use OR logic in location rules', 'rox-dynamic-cpt-fields-engine'),
});

/**
 * Check if a field type is Pro-only
 */
export function isProFieldType(type: string): boolean {
  return PRO_FIELD_TYPES.includes(type as ProFieldType);
}

/**
 * Check if a module is Pro-only
 */
export function isProModule(module: string): boolean {
  return PRO_MODULES.includes(module as ProModule);
}

/**
 * Check if a setting is Pro-only
 */
export function isProSetting(setting: string): boolean {
  return PRO_SETTINGS.includes(setting as ProSetting);
}

/**
 * Check if a location rule is Pro-only
 */
export function isProLocationRule(rule: string): boolean {
  return PRO_LOCATION_RULES.includes(rule as ProLocationRule);
}

/**
 * Check if a feature is Pro-only by category
 */
export function isProFeature(
  feature: string,
  category: FeatureCategory
): boolean {
  switch (category) {
    case 'field_type':
      return isProFieldType(feature);
    case 'module':
      return isProModule(feature);
    case 'setting':
      return isProSetting(feature);
    case 'location_rule':
      return isProLocationRule(feature);
    default:
      return false;
  }
}

/**
 * Get feature description for upgrade modal
 */
export function getFeatureDescription(feature: string): string {
  return proFeatureDescriptions()[feature] || sprintf(__('Unlock %s with Pro', 'rox-dynamic-cpt-fields-engine'), feature);
}

/**
 * Free tier limits
 */
export const FREE_LIMITS = {
  post_types: 3,
  taxonomies: 3,
  field_groups: 5,
  options_pages: 1,
} as const;

export type FreeLimitKey = keyof typeof FREE_LIMITS;

/**
 * Get the free limit for a resource type
 */
export function getFreeLimit(resource: FreeLimitKey): number {
  return FREE_LIMITS[resource];
}

/**
 * Check if free limit is reached
 */
export function isFreeLimitReached(resource: FreeLimitKey, currentCount: number): boolean {
  return currentCount >= FREE_LIMITS[resource];
}
