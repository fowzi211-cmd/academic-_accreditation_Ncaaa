(function () {
  const form = document.querySelector('[data-document-form]');
  if (!form) return;
  const list = form.querySelector('[data-sections]');
  let changed = false;
  const renumber = () => list.querySelectorAll('[data-number]').forEach((item, index) => { item.textContent = index + 1; });
  form.addEventListener('input', () => { changed = true; });
  form.addEventListener('submit', () => { changed = false; });
  window.addEventListener('beforeunload', (event) => { if (changed) event.preventDefault(); });
  form.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button || button.type === 'submit') return;
    const section = button.closest('.doc-section');
    if (button.hasAttribute('data-add')) {
      list.append(form.querySelector('[data-blank]').content.cloneNode(true));
      list.lastElementChild.querySelector('input').focus();
    } else if (button.hasAttribute('data-remove')) {
      if (section.querySelector('textarea').value.trim() !== '' && !confirm(form.dataset.confirmRemove)) return;
      section.remove();
    } else if (button.dataset.move === '-1' && section.previousElementSibling) {
      section.previousElementSibling.before(section);
      button.focus();
    } else if (button.dataset.move === '1' && section.nextElementSibling) {
      section.nextElementSibling.after(section);
      button.focus();
    } else return;
    changed = true;
    renumber();
  });
})();
