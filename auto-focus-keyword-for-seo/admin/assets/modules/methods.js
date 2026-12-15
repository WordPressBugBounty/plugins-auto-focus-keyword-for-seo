const pause = () => new Promise(resolve => setTimeout(resolve, 500));

function failure(body) {
  const detail = body && body.data;
  const message = typeof detail === "string" ? detail : detail && detail.message;
  return new Error(typeof message === "string" && message ? message : data.messages.failed);
}

async function request(action, fields) {
  const params = Qs.stringify({ action, nonce: data.nonce, ...fields });
  let response;
  try {
    response = await axios.post(ajaxurl, params);
  } catch (error) {
    throw failure(error.response && error.response.data);
  }
  const body = response && response.data;
  if (!body || body.success !== true) throw failure(body);
  return body.data;
}

export async function batchFetch() {
  if (this.disabled) return;
  this.errors = [];
  this.syncRequired = [];
  this.logs = [];
  this.sync = false;
  this.fetchingProgress = this.storingProgress = 0;
  if (!this.total_pages || this.focusKeywordCoverage.unreadable) return;

  this.stopFlag = false;
  this.disabled = this.stopFetchBtn = true;
  const batchSize = Number(data.batch_size);
  const posts = [];
  try {
    for (let page = 1; page <= this.total_pages; page++) {
      if (page > 1) await pause();
      if (this.stopFlag) return;
      const batch = await request("bulk_fetch", {
        batchSize,
        page,
        offset: (page - 1) * batchSize,
        totalPages: this.total_pages,
      });
      if (this.stopFlag) return;
      if (!batch || !Array.isArray(batch.posts) || batch.posts.some(item => !item || !Number(item.ID))) {
        throw failure();
      }
      posts.push(...batch.posts);
      this.fetchingProgress = Math.round((page / this.total_pages) * 100);
    }
    // A partial or interrupted list must never be offered for syncing.
    if (!posts.length) throw new Error(data.messages.empty);
    this.syncRequired = posts;
    this.sync = true;
  } catch (error) {
    this.errors = [error.message];
  } finally {
    if (!this.sync) this.fetchingProgress = 0;
    this.disabled = this.stopFetchBtn = false;
  }
}

export async function bulkAdd() {
  if (this.disabled || !this.syncRequired.length) return;
  this.errors = [];
  this.stopFlag = false;
  this.disabled = this.stopStoreBtn = true;
  this.fetchingProgress = this.storingProgress = 0;
  const total = this.syncRequired.length;

  try {
    for (let i = 0; i < total; i++) {
      if (i) await pause();
      if (this.stopFlag) return;
      const post = this.syncRequired[i];
      // Only the ID is authoritative. The server reads the current title.
      const message = await request("bulk_add", { post_id: post.ID });
      if (typeof message !== "string" || !message) throw failure();
      this.logs.unshift({ success: true, data: message, created_at: getCurrentDateTime() });
      this.storingProgress = Math.round(((i + 1) / total) * 100);
    }
    if (!this.stopFlag) this.syncDate = await request("sync_date", { alldone: true });
  } catch (error) {
    this.errors = [error.message];
    this.storingProgress = 0;
  } finally {
    // The last request may have reached WordPress. Re-fetch before retrying.
    this.syncRequired = [];
    this.disabled = this.stopStoreBtn = false;
  }
}

export function bulkStop() {
  // Keep controls locked until the request in flight returns.
  this.stopFlag = true;
}

export function deleteItem(id) {
  if (this.disabled) return;
  this.syncRequired = this.syncRequired.filter(item => item.ID !== id);
}

async function removeEntries(references, bulk) {
  if (this.disabled || !references.length || !confirm(data.messages.confirm)) return;
  this.errors = [];
  this.stopFlag = false;
  this.disabled = true;
  this.stopDeleteBtn = bulk;
  this.deletingProgress = 0;

  try {
    for (let i = 0; i < references.length; i++) {
      if (i) await pause();
      if (this.stopFlag) return;
      const reference = references[i];
      const item = this.sync_logs.find(entry => entry.reference === reference);
      if (!item || !item.removable || !reference || !item.provider) throw failure();
      const result = await request("delete_item", {
        id: item.post_id,
        provider: item.provider,
        reference,
      });
      if (!result || result.removed !== true || result.outcome !== "removed" ||
          Number(result.id) !== Number(item.post_id) || result.provider !== item.provider ||
          result.reference !== reference) throw failure();

      this.sync_logs = this.sync_logs.filter(entry => entry.reference !== reference);
      this.ids = this.ids.filter(id => id !== reference);
      if (bulk) this.deletingProgress = Math.round(((i + 1) / references.length) * 100);
      if (result.warning) {
        this.errors = [result.warning];
        return;
      }
    }
  } catch (error) {
    this.errors = [error.message];
  } finally {
    this.disabled = this.stopDeleteBtn = false;
  }
}

export function deleteLogItem(reference) {
  return removeEntries.call(this, [reference], false);
}

export function bulkDeleteLogs() {
  return removeEntries.call(this, this.ids.slice(), true);
}

export function selectAll(event) {
  this.ids = event.target.checked ? this.selectableIds.slice() : [];
}

function getCurrentDateTime() {
  const currentDate = new Date();
  const year = currentDate.getFullYear();
  const month = String(currentDate.getMonth() + 1).padStart(2, "0");
  const day = String(currentDate.getDate()).padStart(2, "0");
  const hours = String(currentDate.getHours()).padStart(2, "0");
  const minutes = String(currentDate.getMinutes()).padStart(2, "0");
  const seconds = String(currentDate.getSeconds()).padStart(2, "0");

  return `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
}
