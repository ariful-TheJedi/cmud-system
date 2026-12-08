export type Module = 'dashboard' | 'academy' | 'finance' | 'institute';
export type PermissionCategory = { name: string; keys: string[] };
export type PermissionPage = {
    id: string;
    name: string;
    path?: string;
    description: string;
    accessKeys: string[];
    categories: PermissionCategory[];
    accessNote?: string;
};

export const humanize = (value: string) =>
    value
        .replaceAll('_', ' ')
        .replaceAll('.', ' ')
        .replace(/^\w/, (letter) => letter.toUpperCase());

export const pageKeys = (page: PermissionPage) =>
    page.categories.flatMap(({ keys }) => keys);
export const canOpenPage = (page: PermissionPage, permissions: string[]) =>
    page.accessKeys.length > 0 &&
    page.accessKeys.every((key) => permissions.includes(key));

/** Removing a page also removes its actions, so hidden grants do not remain behind. */
export function setPageAccess(
    page: PermissionPage,
    permissions: string[],
    enabled: boolean,
): string[] {
    if (page.accessKeys.length === 0) return permissions;
    return enabled
        ? [...new Set([...permissions, ...page.accessKeys])]
        : permissions.filter((key) => !pageKeys(page).includes(key));
}

/** Required opening permissions stay selected until the page itself is disabled. */
export function setPageActions(
    page: PermissionPage,
    permissions: string[],
    keys: string[],
    enabled: boolean,
): string[] {
    if (!canOpenPage(page, permissions)) return permissions;
    const allowedKeys = keys.filter((key) => pageKeys(page).includes(key));
    return enabled
        ? [...new Set([...permissions, ...allowedKeys])]
        : permissions.filter(
              (key) =>
                  !allowedKeys.includes(key) || page.accessKeys.includes(key),
          );
}
