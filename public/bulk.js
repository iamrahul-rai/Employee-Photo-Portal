document.getElementById('start').onclick = async function () {
  const files = [...document.getElementById('files').files];
  const state = document.getElementById('state'), bar = document.getElementById('bar'), list = document.getElementById('errors');
  if (!files.length) { state.textContent = 'Choose photos first.'; return; }
  if (!document.getElementById('consent').checked) { state.textContent = 'Tick the consent box first.'; return; }
  this.disabled = true; list.textContent = ''; bar.max = files.length; bar.value = 0;
  let ok = 0, failed = 0;
  for (const file of files) {
    const data = new FormData();
    data.append('csrf', this.dataset.csrf); data.append('consent', '1'); data.append('photo', file);
    let error;
    try {
      const res = await fetch('index.php?p=bulkphoto', { method: 'POST', body: data });
      const out = await res.json();
      error = out.ok ? null : out.error;
    } catch (e) { error = 'Server or session error. Reload, sign in and retry'; }
    if (error) { failed++; const li = document.createElement('li'); li.textContent = file.name + ': ' + error; list.appendChild(li); }
    else ok++;
    bar.value = ok + failed;
    state.textContent = `${ok + failed} of ${files.length} processed: ${ok} uploaded, ${failed} failed`;
  }
  this.disabled = false;
};
