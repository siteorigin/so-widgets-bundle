import type * as React from 'react';
declare global {
	const wp: {
		customize?: { control?: <T>(key: string, ready: (control: T) => void) => unknown };
		element: typeof React & {
			RawHTML: React.ComponentType<{ children?: string }>;
			createRoot?: (node: HTMLElement) => {
				render(node: React.ReactNode): void;
				unmount(): void;
			};
			render?: (node: React.ReactNode, target: HTMLElement) => void;
		};
		i18n: {
			__: (message: string, domain?: string) => string;
			_n: (one: string, many: string, count: number, domain?: string) => string;
			sprintf: (format: string, ...args: unknown[]) => string;
		};
		apiFetch: <T>(options: {
			path: string;
			method?: string;
			data?: unknown;
			signal?: AbortSignal;
		}) => Promise<T>;
		keycodes?: {
			isKeyboardEvent: Record<string, (event: KeyboardEvent, key: string) => boolean>;
		};
		blockEditor: any;
		components: any;
		blocks: any;
		data: any;
		richText: any;
		media: any;
		domReady: (fn: () => void) => void;
		hooks: any;
		plugins: any;
		editor: any;
		oldEditor?: any;
		editPost: any;
	};
	namespace JSX {
		type IntrinsicElements = React.JSX.IntrinsicElements;
		type Element = React.JSX.Element;
		interface ElementChildrenAttribute {
			children: {};
		}
		interface IntrinsicAttributes extends React.Attributes {}
	}
}
export {};
