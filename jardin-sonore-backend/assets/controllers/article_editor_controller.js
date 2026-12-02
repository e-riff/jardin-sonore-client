import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = {preview: String};

    connect() {
        this.element.querySelectorAll('[data-row]').forEach(row => this.updateKind(row));
        this.element.querySelectorAll('[data-counter-for]').forEach(output => {
            const field = document.getElementById(output.dataset.counterFor);
            const update = () => { output.textContent = String(field.value.length); };
            field.addEventListener('input', update);
            update();
        });
    }

    async upload(event) {
        const input = event.currentTarget;
        const file = input.files[0];
        if (!file) return;
        const group = input.closest('[data-upload]');
        const status = group.querySelector('[data-upload-status]');
        const body = new FormData();
        body.set('_token', this.element.dataset.token);
        body.set('image', file);
        status.textContent = this.element.dataset.uploadPending;
        input.disabled = true;
        const buttons = [...this.element.querySelectorAll('button[type="submit"], .internal-form__actions button, [data-action="article-editor#preview"]')];
        buttons.forEach(button => { button.disabled = true; });
        try {
            const response = await fetch(this.element.dataset.uploadUrl, {method:'POST',body});
            if (!response.ok) throw new Error('upload');
            const {url} = await response.json();
            group.querySelector('input[type="hidden"]').value = url;
            const preview = group.querySelector('[data-upload-preview]');
            preview.src = url;
            preview.hidden = false;
            status.textContent = '';
        } catch {
            status.textContent = this.element.dataset.uploadError;
        } finally {
            input.disabled = false;
            buttons.forEach(button => { button.disabled = false; });
        }
    }

    changeKind(event) { this.updateKind(event.currentTarget.closest('[data-row]')); }
    updateKind(row) {
        const kind = row.querySelector('select')?.value;
        if (!kind) return;
        row.querySelectorAll('[data-for]').forEach(group => {
            group.hidden = !group.dataset.for.split(' ').includes(kind);
            group.querySelectorAll('input,textarea').forEach(field => { field.disabled = group.hidden; });
        });
    }
    preview() {
        const form = this.element.querySelector('form');
        const values = new FormData(form);
        const field = name => values.get(`article[${name}]`) || '';
        const url = value => /^https?:\/\//i.test(value) ? value : '';
        const blocks = [], sources = [];
        for (const row of this.element.querySelectorAll('[data-row]')) {
            const read = name => row.querySelector(`[name$="[${name}]"]:not(:disabled)`)?.value || '';
            const kind = read('kind');
            if (kind) blocks.push({kind,text:read('text'),items:read('text').split(/\r?\n/).filter(Boolean),attribution:read('attribution'),image:url(read('image')),alt:read('alt')});
            else if (read('label')) sources.push({label:read('label'),url:url(read('url'))});
        }
        const payload = {title:field('title'),summary:field('summary'),author:this.element.dataset.author,publishedAt:this.element.dataset.date,
            blocks,sources,coverImage:url(field('coverImage')),coverAlt:field('coverAlt')};
        this.openPreview(payload);
    }
    previewSaved() { this.openPreview(JSON.parse(this.element.dataset.article)); }
    openPreview(payload) {
        const form = document.createElement('form');
        form.method = 'post';
        form.target = '_blank';
        form.action = this.previewValue;
        form.dataset.turbo = 'false';
        for (const [name,value] of Object.entries({_token:this.element.dataset.token,payload:JSON.stringify(payload)})) {
            const field = document.createElement('input');
            field.type = 'hidden';
            field.name = name;
            field.value = value;
            form.append(field);
        }
        document.body.append(form);
        form.submit();
        form.remove();
    }
    add(event) {
        const collection = event.currentTarget.closest('[data-collection]');
        const template = collection.querySelector('template');
        const index = Number(collection.dataset.index);
        const before = event.currentTarget.closest('[data-row]') || (event.currentTarget.dataset.first ? collection.querySelector('[data-row]') : null) || template;
        before.insertAdjacentHTML('beforebegin', template.innerHTML.replaceAll('__name__', String(index)));
        collection.dataset.index = String(index + 1);
        this.updateKind(before.previousElementSibling);
        before.previousElementSibling.querySelector('input, select, textarea')?.focus();
    }
    remove(event) { event.currentTarget.closest('[data-row]').remove(); }
    up(event) {
        event.preventDefault();
        const row = event.currentTarget.closest('[data-row]');
        if (row.previousElementSibling?.matches('[data-row]')) row.previousElementSibling.before(row);
        event.currentTarget.focus();
    }
    down(event) {
        event.preventDefault();
        const row = event.currentTarget.closest('[data-row]');
        if (row.nextElementSibling?.matches('[data-row]')) row.nextElementSibling.after(row);
        event.currentTarget.focus();
    }
    grab(event) {
        if (event.button !== 0) return;
        event.preventDefault();
        event.currentTarget.setPointerCapture(event.pointerId);
        this.dragged = event.currentTarget.closest('[data-row]');
        this.dragStartY = event.clientY;
        this.dragStartScroll = window.scrollY;
        this.dragged.classList.add('is-moving');
    }
    drag(event) {
        if (!this.dragged) return;
        this.dragged.style.setProperty('--drag-offset', `${event.clientY - this.dragStartY + window.scrollY - this.dragStartScroll}px`);
        this.element.querySelectorAll('.article-drop-before,.article-drop-after').forEach(element => element.classList.remove('article-drop-before','article-drop-after'));
        this.dragged.style.pointerEvents = 'none';
        const row = document.elementFromPoint(event.clientX,event.clientY)?.closest('[data-row]');
        this.dragged.style.pointerEvents = '';
        this.dropRow = null;
        if (!row || row === this.dragged || row.parentElement !== this.dragged.parentElement) return;
        const rect = row.getBoundingClientRect();
        this.dropRow = row;
        this.dropBefore = event.clientY < rect.top + rect.height/2;
        row.classList.add(this.dropBefore ? 'article-drop-before' : 'article-drop-after');
        event.currentTarget.setPointerCapture(event.pointerId);
    }
    release(event) {
        if (this.dragged && this.dropRow && event?.type !== 'pointercancel') {
            if (this.dropBefore) this.dropRow.before(this.dragged);
            else this.dropRow.after(this.dragged);
        }
        this.dragged?.classList.remove('is-moving');
        this.dragged?.style.removeProperty('--drag-offset');
        this.element.querySelectorAll('.article-drop-before,.article-drop-after').forEach(element => element.classList.remove('article-drop-before','article-drop-after'));
        this.dropRow = null;
        this.dragged = null;
    }
}
