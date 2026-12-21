/**
 * Builders can create controls in a preview iframe before moving them into
 * the parent document. Adopted nodes retain their original JS constructors.
 */
export function isHTML(node: EventTarget | null): node is HTMLElement {
	return (
		!!node &&
		'nodeType' in node &&
		node.nodeType === 1 &&
		(node as Element).namespaceURI === 'http://www.w3.org/1999/xhtml'
	);
}

export function isVideo(node: HTMLElement): node is HTMLVideoElement {
	return node.localName === 'video';
}

export function isForm(node: HTMLElement): node is HTMLFormElement {
	return node.localName === 'form';
}
