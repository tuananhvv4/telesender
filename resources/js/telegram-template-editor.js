import { Editor, Mark, Node as TiptapNode, mergeAttributes } from '@tiptap/core';
import Placeholder from '@tiptap/extension-placeholder';
import StarterKit from '@tiptap/starter-kit';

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

function tokenizedContent(value, parseMode, emojiMap) {
  const source = String(value || '');
  const html = String(parseMode || '').toUpperCase() === 'HTML'
    ? preserveLegacyHtmlLineBreaks(source)
    : escapeHtml(source).replace(/\r?\n/g, '<br>');

  return html.replace(/\{\{ce:([a-z0-9._-]+)\}\}/ig, (token, slugValue) => {
    const slug = String(slugValue).toLowerCase();
    const emoji = emojiMap.get(slug);
    if (!emoji) return escapeHtml(token);

    return `<span data-premium-emoji="${escapeHtml(slug)}" data-editor-emoji-token="${escapeHtml(token)}" data-emoji-fallback="${escapeHtml(emoji.fallback_emoji || '')}" data-emoji-preview="${escapeHtml(emoji.preview_url || '')}">${escapeHtml(emoji.fallback_emoji || '')}</span>`;
  });
}

function textContent(node) {
  if (!node) return '';
  if (node.type === 'text') return node.text || '';
  return (node.content || []).map(textContent).join('');
}

function serializeInline(node) {
  if (node.type === 'premiumEmoji') return node.attrs?.token || `{{ce:${node.attrs?.slug || ''}}}`;
  if (node.type === 'hardBreak') return '<br>';
  if (node.type !== 'text') return (node.content || []).map(serializeInline).join('');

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

function serializeListItem(item, marker, depth) {
  const prefix = `${'\u2003'.repeat(depth)}${marker}`;
  const parts = [];
  for (const child of item.content || []) {
    if (child.type === 'bulletList' || child.type === 'orderedList') {
      parts.push(serializeBlock(child, depth + 1));
    } else {
      parts.push((child.content || []).map(serializeInline).join(''));
    }
  }
  return `${prefix}${parts.join('<br>')}`;
}

function serializeBlock(node, depth = 0) {
  if (node.type === 'paragraph') return (node.content || []).map(serializeInline).join('');
  if (node.type === 'blockquote') return `<blockquote>${(node.content || []).map((child) => serializeBlock(child, depth)).join('<br>')}</blockquote>`;
  if (node.type === 'codeBlock') return `<pre>${escapeHtml(textContent(node))}</pre>`;
  if (node.type === 'bulletList') return (node.content || []).map((item) => serializeListItem(item, '• ', depth)).join('<br>');
  if (node.type === 'orderedList') return (node.content || []).map((item, index) => serializeListItem(item, `${index + 1}. `, depth)).join('<br>');
  return (node.content || []).map((child) => serializeBlock(child, depth)).join('<br>');
}

function serializeDocument(documentNode, parseMode) {
  const blocks = (documentNode.content || []).map((node) => serializeBlock(node));
  const html = blocks.reduce((output, block, index) => {
    if (index === 0) return block;

    const previous = blocks[index - 1] || '';
    const separator = previous.endsWith('<br>') || block.startsWith('<br>') ? '' : '<br>';
    return `${output}${separator}${block}`;
  }, '');

  if (String(parseMode || '').toUpperCase() === 'HTML') return html;
  const holder = document.createElement('div');
  holder.innerHTML = html.replace(/<br>/g, '\n');
  return holder.textContent || '';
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
        link: { openOnClick: false, autolink: true, protocols: ['tg'] },
      }),
      Placeholder.configure({ placeholder: options.element.dataset.placeholder || 'Nhập nội dung tin nhắn...' }),
      Spoiler,
      PremiumEmoji,
    ],
    content: tokenizedContent(options.content, getParseMode(), emojiMap),
    editorProps: {
      attributes: {
        class: 'ProseMirror telegram-editor-content',
        spellcheck: 'true',
      },
      transformPastedHTML: (html) => html,
    },
    onUpdate: ({ editor: current }) => options.onUpdate?.(serializeDocument(current.getJSON(), getParseMode())),
    onSelectionUpdate: ({ editor: current }) => syncToolbar(current, root),
    onTransaction: ({ editor: current }) => syncToolbar(current, root),
  });

  bindToolbar(editor, root, options.forceHtml || (() => {}));
  syncToolbar(editor, root);

  return {
    destroy: () => editor.destroy(),
    focus: () => editor.chain().focus().run(),
    getValue: () => serializeDocument(editor.getJSON(), getParseMode()),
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
  };
  return map[command] ? editor.isActive(map[command]) : false;
}

function syncToolbar(editor, root) {
  root.querySelectorAll('[data-editor-command],[data-editor-block],[data-editor-action]').forEach((button) => {
    const command = button.dataset.editorCommand || button.dataset.editorBlock || button.dataset.editorAction || '';
    const active = commandState(editor, command);
    button.classList.toggle('active', active);
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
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
