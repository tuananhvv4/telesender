import { Editor, Mark, Node as TiptapNode, mergeAttributes } from '@tiptap/core';
import Placeholder from '@tiptap/extension-placeholder';
import StarterKit from '@tiptap/starter-kit';
import { TableKit } from '@tiptap/extension-table';

const escapeHtml = (value) => String(value ?? '')
  .replaceAll('&', '&amp;')
  .replaceAll('<', '&lt;')
  .replaceAll('>', '&gt;')
  .replaceAll('"', '&quot;')
  .replaceAll("'", '&#039;');

const validLink = (href) => /^(https?:|tg:)/i.test(String(href || '').trim());

function preserveLegacyHtmlLineBreaks(value) {
  const template = document.createElement('template');
  template.innerHTML = String(value || '').replace(/\r\n?/g, '\n');
  const walker = document.createTreeWalker(template.content, NodeFilter.SHOW_TEXT);
  const textNodes = [];
  let current = walker.nextNode();

  while (current) {
    textNodes.push(current);
    current = walker.nextNode();
  }

  textNodes.forEach((textNode) => {
    const text = textNode.textContent || '';
    const parent = textNode.parentElement;

    if (!text.includes('\n') || parent?.closest('pre')) return;

    const fragment = document.createDocumentFragment();
    text.split('\n').forEach((part, index) => {
      if (index > 0) fragment.appendChild(document.createElement('br'));
      if (part !== '') fragment.appendChild(document.createTextNode(part));
    });
    textNode.replaceWith(fragment);
  });

  return template.innerHTML;
}

function normalizePastedHtml(value) {
  const source = document.createElement('template');
  source.innerHTML = String(value || '').replace(/\r\n?/g, '\n');

  const allowedTags = new Set([
    'A', 'B', 'BLOCKQUOTE', 'BR', 'CODE', 'DEL', 'EM', 'I', 'PRE', 'S', 'STRIKE',
    'STRONG', 'TG-SPOILER', 'U', 'INS', 'UL', 'OL', 'LI', 'P', 'DIV',
    'TABLE', 'TBODY', 'THEAD', 'TFOOT', 'TR', 'TH', 'TD',
  ]);

  const cleanNode = (node) => {
    if (node.nodeType === Node.TEXT_NODE) {
      return document.createTextNode(node.textContent || '');
    }

    if (!(node instanceof HTMLElement)) {
      return document.createDocumentFragment();
    }

    if (['SCRIPT', 'STYLE', 'NOSCRIPT'].includes(node.tagName)) {
      return document.createDocumentFragment();
    }

    if (node.tagName === 'SPAN' && node.hasAttribute('data-premium-emoji')) {
      const clean = document.createElement('span');
      ['data-premium-emoji', 'data-editor-emoji-token', 'data-emoji-fallback', 'data-emoji-preview'].forEach((attribute) => {
        const attributeValue = node.getAttribute(attribute);
        if (attributeValue !== null) clean.setAttribute(attribute, attributeValue);
      });
      clean.textContent = node.getAttribute('data-emoji-fallback') || node.textContent || '';
      return clean;
    }

    if (!allowedTags.has(node.tagName)) {
      const fragment = document.createDocumentFragment();
      node.childNodes.forEach((child) => fragment.appendChild(cleanNode(child)));
      return fragment;
    }

    const clean = document.createElement(node.tagName.toLowerCase());

    if (node.tagName === 'A') {
      const href = (node.getAttribute('href') || '').trim();
      if (validLink(href)) clean.setAttribute('href', href);
    }

    if (['TH', 'TD'].includes(node.tagName)) {
      ['colspan', 'rowspan'].forEach((attribute) => {
        const value = Number.parseInt(node.getAttribute(attribute) || '', 10);
        if (Number.isInteger(value) && value > 1) clean.setAttribute(attribute, String(value));
      });
    }

    node.childNodes.forEach((child) => clean.appendChild(cleanNode(child)));
    return clean;
  };

  const output = document.createElement('div');
  source.content.childNodes.forEach((node) => output.appendChild(cleanNode(node)));
  return output.innerHTML;
}

function pastedHtmlAsPlainText(value) {
  const source = document.createElement('template');
  source.innerHTML = normalizePastedHtml(value);
  const blockTags = new Set(['BLOCKQUOTE', 'DIV', 'LI', 'OL', 'P', 'PRE', 'UL', 'TABLE', 'TR']);

  const readNode = (node) => {
    if (node.nodeType === Node.TEXT_NODE) return node.textContent || '';
    if (!(node instanceof HTMLElement)) return '';
    if (node.tagName === 'BR') return '\n';

    let content = Array.from(node.childNodes).map(readNode).join('');
    if (blockTags.has(node.tagName) && !content.endsWith('\n')) content += '\n';
    return content;
  };

  const text = Array.from(source.content.childNodes).map(readNode).join('').replace(/\n+$/g, '');
  return escapeHtml(text).replace(/\n/g, '<br>');
}

function plainModeShortcut(event) {
  if (!(event.metaKey || event.ctrlKey)) return false;
  const key = String(event.key || '').toLowerCase();
  return ['b', 'e', 'i', 'u'].includes(key)
    || (event.shiftKey && ['7', '8', '9', 's'].includes(key))
    || (event.altKey && key === '0');
}

const Spoiler = Mark.create({
  name: 'telegramSpoiler',
  parseHTML: () => [{ tag: 'tg-spoiler' }],
  renderHTML: ({ HTMLAttributes }) => ['tg-spoiler', mergeAttributes(HTMLAttributes), 0],
});

const PremiumEmoji = TiptapNode.create({
  name: 'premiumEmoji',
  group: 'inline',
  inline: true,
  atom: true,
  selectable: true,

  addAttributes() {
    return {
      slug: { default: '' },
      token: { default: '' },
      fallback: { default: '' },
      previewUrl: { default: '' },
    };
  },

  parseHTML() {
    return [{
      tag: 'span[data-premium-emoji]',
      getAttrs: (element) => ({
        slug: element.getAttribute('data-premium-emoji') || '',
        token: element.getAttribute('data-editor-emoji-token') || '',
        fallback: element.getAttribute('data-emoji-fallback') || '',
        previewUrl: element.getAttribute('data-emoji-preview') || '',
      }),
    }];
  },

  renderHTML({ node }) {
    return ['span', {
      class: 'template-editor-emoji',
      'data-premium-emoji': node.attrs.slug,
      'data-editor-emoji-token': node.attrs.token,
      'data-emoji-fallback': node.attrs.fallback,
      'data-emoji-preview': node.attrs.previewUrl,
    }, node.attrs.fallback || node.attrs.slug];
  },

  addNodeView() {
    return ({ node }) => {
      const dom = document.createElement('span');
      dom.className = 'template-editor-emoji';
      dom.dataset.editorEmojiToken = node.attrs.token;
      dom.dataset.premiumEmoji = node.attrs.slug;
      dom.contentEditable = 'false';

      const visual = document.createElement('span');
      visual.className = 'custom-emoji-preview template-inline-emoji';
      const fallback = document.createElement('span');
      fallback.className = 'custom-emoji-fallback';
      fallback.textContent = node.attrs.fallback || '';
      visual.appendChild(fallback);

      if (node.attrs.previewUrl) {
        const image = document.createElement('img');
        image.className = 'custom-emoji-image';
        image.src = node.attrs.previewUrl;
        image.alt = '';
        image.loading = 'lazy';
        image.decoding = 'async';
        image.addEventListener('load', () => visual.classList.add('is-loaded'), { once: true });
        image.addEventListener('error', () => image.remove(), { once: true });
        visual.appendChild(image);
      }

      dom.appendChild(visual);
      return { dom };
    };
  },
});

const EDITOR_BLOCK_TAGS = new Set(['BLOCKQUOTE', 'PRE', 'TABLE', 'UL', 'OL', 'P', 'DIV']);

function splitInlineNodeOnBr(node) {
  if (node.nodeType === Node.TEXT_NODE) {
    return [[node.cloneNode(true)]];
  }

  if (!(node instanceof HTMLElement)) {
    return [[]];
  }

  if (node.tagName === 'BR') {
    return [[], []];
  }

  if (node.tagName === 'SPAN' && node.hasAttribute('data-premium-emoji')) {
    return [[node.cloneNode(true)]];
  }

  let lines = [[]];
  node.childNodes.forEach((child) => {
    const childLines = splitInlineNodeOnBr(child);
    lines[lines.length - 1].push(...childLines[0]);
    for (let index = 1; index < childLines.length; index++) {
      lines.push(childLines[index]);
    }
  });

  return lines.map((lineNodes) => {
    if (lineNodes.length === 0) {
      return [];
    }
    const wrapper = node.cloneNode(false);
    lineNodes.forEach((lineNode) => wrapper.appendChild(lineNode));
    return [wrapper];
  });
}

function isLineEmpty(lineNodes) {
  return lineNodes.every(
    (node) => node.nodeType === Node.TEXT_NODE && (node.textContent || '') === ''
  );
}

function splitInlineRunToParagraphs(nodes, precededByBlock, followedByBlock) {
  const lines = [[]];
  nodes.forEach((node) => {
    const nodeLines = splitInlineNodeOnBr(node);
    lines[lines.length - 1].push(...nodeLines[0]);
    for (let index = 1; index < nodeLines.length; index++) {
      lines.push(nodeLines[index]);
    }
  });

  if (precededByBlock && lines.length > 0 && isLineEmpty(lines[0])) {
    lines.shift();
  }
  if (followedByBlock && lines.length > 0 && isLineEmpty(lines[lines.length - 1])) {
    lines.pop();
  }

  return lines.map((lineNodes) => {
    const paragraph = document.createElement('p');
    lineNodes.forEach((lineNode) => paragraph.appendChild(lineNode));
    return paragraph;
  });
}

function normalizeContainerToBlocks(container) {
  const output = document.createElement('div');
  let inlineRun = [];
  let lastWasBlock = false;

  const flushInlineRun = (followedByBlock) => {
    if (inlineRun.length === 0) return;
    const paragraphs = splitInlineRunToParagraphs(inlineRun, lastWasBlock, followedByBlock);
    paragraphs.forEach((paragraph) => output.appendChild(paragraph));
    inlineRun = [];
  };

  Array.from(container.childNodes).forEach((node) => {
    if (node instanceof HTMLElement && EDITOR_BLOCK_TAGS.has(node.tagName)) {
      flushInlineRun(true);
      if (node.tagName === 'BLOCKQUOTE') {
        const quote = document.createElement('blockquote');
        quote.innerHTML = normalizeContainerToBlocks(node);
        output.appendChild(quote);
      } else {
        output.appendChild(node.cloneNode(true));
      }
      lastWasBlock = true;
      return;
    }

    inlineRun.push(node);
  });

  flushInlineRun(false);
  return output.innerHTML;
}

function tokenizedContent(value, parseMode, emojiMap) {
  const source = String(value || '');
  const mode = String(parseMode || '').toUpperCase();

  if (mode !== 'HTML') {
    const lines = source.replace(/\r\n?/g, '\n').split('\n');
    return lines.map((line) => `<p>${line === '' ? '' : escapeHtml(line)}</p>`).join('');
  }

  const htmlWithBreaks = preserveLegacyHtmlLineBreaks(source);
  const tokenizedHtml = htmlWithBreaks.replace(/\{\{ce:([a-z0-9._-]+)\}\}/ig, (token, slugValue) => {
    const slug = String(slugValue).toLowerCase();
    const emoji = emojiMap.get(slug);
    if (!emoji) return escapeHtml(token);

    return `<span data-premium-emoji="${escapeHtml(slug)}" data-editor-emoji-token="${escapeHtml(token)}" data-emoji-fallback="${escapeHtml(emoji.fallback_emoji || '')}" data-emoji-preview="${escapeHtml(emoji.preview_url || '')}">${escapeHtml(emoji.fallback_emoji || '')}</span>`;
  });

  const template = document.createElement('template');
  template.innerHTML = tokenizedHtml;
  return normalizeContainerToBlocks(template.content);
}

function textContent(node) {
  if (!node) return '';
  if (node.type === 'text') return node.text || '';
  if (node.type === 'hardBreak') return '\n';
  return (node.content || []).map(textContent).join('');
}

function serializeInline(node, plainText = false) {
  if (node.type === 'premiumEmoji') {
    return node.attrs?.token || `{{ce:${node.attrs?.slug || ''}}}`;
  }
  if (node.type === 'hardBreak') return plainText ? '\n' : '<br>';
  if (node.type !== 'text') return (node.content || []).map((child) => serializeInline(child, plainText)).join('');

  if (plainText) return node.text || '';

  let value = escapeHtml(node.text || '');
  for (const mark of node.marks || []) {
    if (mark.type === 'bold') value = `<b>${value}</b>`;
    else if (mark.type === 'italic') value = `<i>${value}</i>`;
    else if (mark.type === 'underline') value = `<u>${value}</u>`;
    else if (mark.type === 'strike') value = `<s>${value}</s>`;
    else if (mark.type === 'code') value = `<code>${value}</code>`;
    else if (mark.type === 'telegramSpoiler') value = `<tg-spoiler>${value}</tg-spoiler>`;
    else if (mark.type === 'link' && validLink(mark.attrs?.href)) value = `<a href="${escapeHtml(mark.attrs.href)}">${value}</a>`;
  }
  return value;
}

function serializeListItem(item, marker, depth, plainText = false) {
  const prefix = `${'\u2003'.repeat(depth)}${marker}`;
  const parts = [];
  for (const child of item.content || []) {
    if (child.type === 'bulletList' || child.type === 'orderedList') {
      parts.push(serializeBlock(child, depth + 1, plainText));
    } else {
      parts.push((child.content || []).map((node) => serializeInline(node, plainText)).join(''));
    }
  }
  return `${prefix}${parts.join(plainText ? '\n' : '<br>')}`;
}

function serializeTableCell(cell, plainText = false) {
  const content = (cell.content || []).map((child) => serializeBlock(child, 0, plainText)).join(plainText ? '\n' : '<br>');

  if (plainText) return content;

  const tag = cell.type === 'tableHeader' ? 'th' : 'td';
  const attributes = [];
  const colspan = Number(cell.attrs?.colspan || 1);
  const rowspan = Number(cell.attrs?.rowspan || 1);
  if (colspan > 1) attributes.push(` colspan="${colspan}"`);
  if (rowspan > 1) attributes.push(` rowspan="${rowspan}"`);
  return `<${tag}${attributes.join('')}>${content}</${tag}>`;
}

function serializeTable(node, plainText = false) {
  const rows = (node.content || []).map((row) => {
    const cells = (row.content || []).map((cell) => serializeTableCell(cell, plainText));
    return plainText ? cells.join(' | ') : `<tr>${cells.join('')}</tr>`;
  });

  return plainText ? rows.join('\n') : `<table bordered compact>${rows.join('')}</table>`;
}

function serializeBlock(node, depth = 0, plainText = false) {
  if (node.type === 'paragraph') return (node.content || []).map((child) => serializeInline(child, plainText)).join('');
  if (node.type === 'blockquote') {
    const content = (node.content || []).map((child) => serializeBlock(child, depth, plainText)).join(plainText ? '\n' : '<br>');
    return plainText ? content : `<blockquote>${content}</blockquote>`;
  }
  if (node.type === 'codeBlock') return plainText ? textContent(node) : `<pre>${escapeHtml(textContent(node))}</pre>`;
  if (node.type === 'bulletList') return (node.content || []).map((item) => serializeListItem(item, '• ', depth, plainText)).join(plainText ? '\n' : '<br>');
  if (node.type === 'orderedList') return (node.content || []).map((item, index) => serializeListItem(item, `${index + 1}. `, depth, plainText)).join(plainText ? '\n' : '<br>');
  if (node.type === 'table') return serializeTable(node, plainText);
  return (node.content || []).map((child) => serializeBlock(child, depth, plainText)).join(plainText ? '\n' : '<br>');
}

function serializeDocument(documentNode, parseMode) {
  const plainText = String(parseMode || '').toUpperCase() !== 'HTML';
  const blocks = (documentNode.content || []).map((node) => serializeBlock(node, 0, plainText));
  if (blocks.length === 1 && blocks[0] === '') return '';
  return blocks.join(plainText ? '\n' : '<br>');
}

function documentHasRichContent(node) {
  if (!node) return false;
  if (node.type === 'premiumEmoji') return true;
  if (['blockquote', 'codeBlock', 'bulletList', 'orderedList', 'table'].includes(node.type)) return true;
  if ((node.marks || []).length > 0) return true;
  return (node.content || []).some(documentHasRichContent);
}

function syncMode(root, element, parseMode) {
  const mode = String(parseMode || 'HTML').toUpperCase();
  const richTextEnabled = mode === 'HTML';
  element.dataset.editorMode = mode;

  root.querySelectorAll('[data-editor-command],[data-editor-block],[data-editor-action],[data-editor-emoji-toggle]').forEach((button) => {
    const command = button.dataset.editorCommand || button.dataset.editorBlock || button.dataset.editorAction || '';
    const alwaysEnabled = command === 'undo' || command === 'redo';
    button.disabled = !richTextEnabled && !alwaysEnabled;
    button.setAttribute('aria-disabled', button.disabled ? 'true' : 'false');
    if (button.disabled) {
      button.classList.remove('active', 'mixed');
      button.setAttribute('aria-pressed', 'false');
    }
  });
}

function create(options) {
  const emojiMap = new Map((options.emojis || []).map((emoji) => [String(emoji.slug || '').toLowerCase(), emoji]));
  const root = options.root || options.element.closest('[data-template-form]') || document;
  const getParseMode = options.getParseMode || (() => 'HTML');

  const editor = new Editor({
    element: options.element,
    extensions: [
      StarterKit.configure({
        heading: false,
        horizontalRule: false,
        link: { openOnClick: false, autolink: false, protocols: ['tg'] },
      }),
      Placeholder.configure({ placeholder: options.element.dataset.placeholder || 'Nhập nội dung tin nhắn...' }),
      TableKit.configure({
        table: {
          resizable: false,
          allowTableNodeSelection: true,
        },
      }),
      Spoiler,
      PremiumEmoji,
    ],
    content: tokenizedContent(options.content, getParseMode(), emojiMap),
    editorProps: {
      attributes: {
        class: 'ProseMirror telegram-editor-content',
        spellcheck: 'true',
      },
      transformPastedHTML: (html) => String(getParseMode()).toUpperCase() === 'HTML'
        ? normalizePastedHtml(html)
        : pastedHtmlAsPlainText(html),
      transformPastedText: (text) => String(text || '').replace(/\r\n?/g, '\n'),
      handleTextInput: (view, from, to, text) => {
        if (String(getParseMode()).toUpperCase() === 'HTML') return false;
        view.dispatch(view.state.tr.insertText(text, from, to));
        return true;
      },
      handleKeyDown: (_view, event) => String(getParseMode()).toUpperCase() !== 'HTML' && plainModeShortcut(event),
    },
    onUpdate: ({ editor: current }) => options.onUpdate?.(serializeDocument(current.getJSON(), getParseMode())),
    onSelectionUpdate: ({ editor: current }) => syncToolbar(current, root),
    onTransaction: ({ editor: current }) => syncToolbar(current, root),
  });

  bindToolbar(editor, root, options.forceHtml || (() => {}));
  syncMode(root, options.element, getParseMode());
  syncToolbar(editor, root);

  return {
    destroy: () => editor.destroy(),
    focus: () => editor.chain().focus().run(),
    getValue: (parseMode = getParseMode()) => serializeDocument(editor.getJSON(), parseMode),
    hasRichContent: () => documentHasRichContent(editor.getJSON()),
    setMode: (parseMode) => {
      syncMode(root, options.element, parseMode);
      syncToolbar(editor, root);
    },
    insertEmoji(emoji) {
      editor.chain().focus().insertContent({
        type: 'premiumEmoji',
        attrs: {
          slug: emoji.slug || '',
          token: emoji.token || `{{ce:${emoji.slug || ''}}}`,
          fallback: emoji.fallback_emoji || '',
          previewUrl: emoji.preview_url || '',
        },
      }).run();
    },
    setContent: (value, parseMode = getParseMode()) => editor.commands.setContent(tokenizedContent(value, parseMode, emojiMap), false),
  };
}

function commandState(editor, command) {
  const map = {
    bold: 'bold', italic: 'italic', underline: 'underline', strikeThrough: 'strike',
    inlineCode: 'code', spoiler: 'telegramSpoiler', blockquote: 'blockquote', pre: 'codeBlock',
    unorderedList: 'bulletList', orderedList: 'orderedList', link: 'link',
    addRowBefore: 'table', addRowAfter: 'table', deleteRow: 'table',
    addColumnBefore: 'table', addColumnAfter: 'table', deleteColumn: 'table',
    toggleHeaderRow: 'table', deleteTable: 'table',
  };
  const target = map[command];
  if (!target) return false;

  const markCommands = new Set(['bold', 'italic', 'underline', 'strikeThrough', 'inlineCode', 'spoiler', 'link']);
  const { from, to, empty } = editor.state.selection;

  if (empty || !markCommands.has(command)) return editor.isActive(target);

  let marked = false;
  let unmarked = false;
  editor.state.doc.nodesBetween(from, to, (node) => {
    if (!node.isText || !node.text?.trim()) return;
    if (node.marks.some((mark) => mark.type.name === target)) marked = true;
    else unmarked = true;
  });

  return {
    active: marked && !unmarked,
    mixed: marked && unmarked,
  };
}

function syncToolbar(editor, root) {
  const richTextEnabled = String(editor.options.element?.dataset?.editorMode || 'HTML').toUpperCase() === 'HTML';
  const tableActive = editor.isActive('table');
  root.querySelector('[data-template-rich-editor]')?.classList.toggle('table-context', richTextEnabled && tableActive);

  root.querySelectorAll('[data-editor-command],[data-editor-block],[data-editor-action]').forEach((button) => {
    if (button.hasAttribute('data-editor-table-only')) {
      const enabled = richTextEnabled && tableActive;
      button.disabled = !enabled;
      button.setAttribute('aria-disabled', enabled ? 'false' : 'true');
      button.classList.remove('active', 'mixed');
      button.setAttribute('aria-pressed', 'false');
      return;
    }

    if (button.disabled) {
      button.classList.remove('active', 'mixed');
      button.setAttribute('aria-pressed', 'false');
      return;
    }

    const command = button.dataset.editorCommand || button.dataset.editorBlock || button.dataset.editorAction || '';
    const state = commandState(editor, command);
    const active = typeof state === 'object' ? state.active : state;
    const mixed = typeof state === 'object' ? state.mixed : false;
    button.classList.toggle('active', active && !mixed);
    button.classList.toggle('mixed', mixed);
    button.setAttribute('aria-pressed', mixed ? 'mixed' : active ? 'true' : 'false');
  });
}

function bindToolbar(editor, root, forceHtml) {
  root.querySelectorAll('[data-editor-command],[data-editor-block],[data-editor-action]').forEach((button) => {
    button.addEventListener('mousedown', (event) => event.preventDefault());
    button.addEventListener('click', () => {
      const command = button.dataset.editorCommand || button.dataset.editorBlock || button.dataset.editorAction || '';
      if (!['undo', 'redo'].includes(command)) forceHtml();
      const chain = editor.chain().focus();
      if (command === 'bold') chain.toggleBold().run();
      else if (command === 'italic') chain.toggleItalic().run();
      else if (command === 'underline') chain.toggleUnderline().run();
      else if (command === 'strikeThrough') chain.toggleStrike().run();
      else if (command === 'inlineCode') chain.toggleCode().run();
      else if (command === 'spoiler') chain.toggleMark('telegramSpoiler').run();
      else if (command === 'blockquote') chain.toggleBlockquote().run();
      else if (command === 'pre') chain.toggleCodeBlock().run();
      else if (command === 'unorderedList') chain.toggleBulletList().run();
      else if (command === 'orderedList') chain.toggleOrderedList().run();
      else if (command === 'insertTable') chain.insertTable({ rows: 3, cols: 3, withHeaderRow: true }).run();
      else if (command === 'addRowBefore') chain.addRowBefore().run();
      else if (command === 'addRowAfter') chain.addRowAfter().run();
      else if (command === 'deleteRow') chain.deleteRow().run();
      else if (command === 'addColumnBefore') chain.addColumnBefore().run();
      else if (command === 'addColumnAfter') chain.addColumnAfter().run();
      else if (command === 'deleteColumn') chain.deleteColumn().run();
      else if (command === 'toggleHeaderRow') chain.toggleHeaderRow().run();
      else if (command === 'deleteTable') chain.deleteTable().run();
      else if (command === 'indent') chain.sinkListItem('listItem').run();
      else if (command === 'outdent') chain.liftListItem('listItem').run();
      else if (command === 'removeFormat') chain.unsetAllMarks().clearNodes().run();
      else if (command === 'undo') chain.undo().run();
      else if (command === 'redo') chain.redo().run();
      else if (command === 'link') {
        const previous = editor.getAttributes('link').href || 'https://';
        const entered = window.prompt('Nhập liên kết (https://... hoặc tg://...):', previous);
        if (entered === null) return;
        const href = entered.trim();
        if (href === '') chain.unsetLink().run();
        else if (validLink(href)) chain.extendMarkRange('link').setLink({ href }).run();
        else window.alert('Liên kết phải bắt đầu bằng http://, https:// hoặc tg://.');
      }
      syncToolbar(editor, root);
    });
  });
}

window.TeleSenderTelegramEditor = { create };
