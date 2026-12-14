/**
 * @package SW JProjects
 * @license GNU/GPL3
 */
(() => {
    'use strict';

    const options = Joomla.getOptions('com_swjprojects.relations');
    const select = document.getElementById('jform_related_projects');
    const preview = document.getElementById('project-group-preview');

    if (!options || !select || !preview) {
        return;
    }

    const {groups, labels} = options;
    const project = String(options.id);
    const currentKey = groups[project];
    const members = new Map();

    Object.entries(groups).forEach(([id, key]) => {
        if (!members.has(key)) {
            members.set(key, []);
        }
        members.get(key).push(id);
    });

    const current = members.get(currentKey) || (options.id ? [project] : []);
    const approval = document.getElementById('project-group-approve');
    const confirmation = document.getElementById('jform_relations_confirm');
    const title = document.querySelector('#item-form input[required][name$="[title]"]');
    const names = ids => ids.map(id => {
        if (id === '0') {
            return title?.value.trim() || options.newLabel;
        }
        return labels[id] || '#' + id;
    }).join(', ');
    const incoming = preview.querySelector('[data-incoming]');
    const list = incoming.querySelector('ul');
    let pending = '';

    function update() {
        const selected = Array.from(select.selectedOptions, option => option.value).filter(Boolean);
        const keys = [...new Set(selected.map(id => groups[id]).filter(key => key && key !== currentKey))].sort();
        const merge = keys.length > 0;
        const leaving = !selected.length && currentKey;
        const result = new Set(merge && current.length ? current : [project]);

        selected.forEach(id => result.add(id));
        list.replaceChildren();

        keys.forEach(key => {
            const ids = members.get(key);
            ids.forEach(id => result.add(id));
            const li = document.createElement('li');
            li.textContent = '(' + ids.length + ') ' + names(ids);
            list.append(li);
        });

        preview.hidden = !selected.length && !currentKey;
        preview.querySelector('[data-current]').hidden = !current.length;
        preview.querySelector('[data-current-count]').textContent = '(' + current.length + ')';
        preview.querySelector('[data-current] p').textContent = names(current);
        preview.querySelector('[data-result-count]').textContent = '(' + result.size + ')';
        preview.querySelector('[data-result]').textContent = names([...result]);
        preview.querySelector('[data-leave]').hidden = !leaving;
        incoming.hidden = !merge;
        preview.querySelector('[data-merge]').hidden = !merge;
        approval.checked = false;
        approval.required = merge;
        pending = keys.join(',');
        confirmation.value = '';
    }

    if (!options.id && title) {
        title.addEventListener('change', update);
    }
    select.addEventListener('change', update);
    approval.addEventListener('change', () => {
        confirmation.value = approval.checked ? pending : '';
    });
    update();
})();
