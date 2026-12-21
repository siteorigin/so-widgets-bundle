export const t = (message: string) => wp.i18n.__(message, 'so-widgets-bundle');
export const format = (message: string, ...args: unknown[]) => wp.i18n.sprintf(t(message), ...args);
