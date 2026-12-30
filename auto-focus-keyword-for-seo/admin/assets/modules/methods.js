const pause = () => new Promise(resolve => setTimeout(resolve, 500));
const forms = new Map();
const accents = "[\u0300-\u036f\u0591-\u05c7\u064b-\u065f\u0670]";
const accent = new RegExp(accents);
const signs = new RegExp("." + accents + "*", "gu");
const capitals = { I: "ı", SS: "ß" };
const letters = {
  æ: "ae", œ: "oe", ß: "s\u0338s", ø: "o\u0338", ł: "l\u0338", đ: "d\u0338", ı: "i\u0338", ș: "s\u0327", ț: "t\u0327", ς: "σ",
};

// The signs of a text, each letter with its accents, in the form in which the page compares what it shows with what somebody types.
// WordPress shows "10x20 - men's" with other signs, a phone rounds some of them, and a text editor leaves hyphens that do not show
// and spaces that never break. Two single quotes are a double one, and some languages put a space beside it. The Korean letters
// that stand alone, as in ㅠㅠ, make no syllable with their neighbours. In capitals, the Turkish ı is an I, ß is SS, and Greek
// drops its accents. The accents come apart from the letters that people write without them. The other marks stay on theirs:
// without it, a Japanese syllable or a Russian й is another letter.
function form(text) {
  if (!forms.has(text)) {
    forms.set(text, text
      .replace(/[\p{Cf}\ufe0e\ufe0f]/gu, "").replace(/\s+/g, " ").trim()
      .replace(/[‘’‚‹›′´`ʻʼ＇\u05f3]/g, "'").replace(/[«»„“”″＂\u05f4]|''/g, '"').replace(/ ?(['"]) ?/g, "$1")
      .replace(/[\p{Pd}−~～]+/gu, "-").replace(/×/g, "x")
      .replace(/[^\u3131-\u318e]+/g, words => words.normalize("NFKC"))
      .replace(/I|SS|[ΑΕΗΙΟΥΩ]/g, letter => capitals[letter] || letter + "\u0301").toLowerCase().replace(/i\u0307/g, "i")
      .replace(/[\u00df-\u024f\u0370-\u03ffё\u0622-\u0626\u1e00-\u1fff]/g, letter => letters[letter] || letter.normalize("NFD"))
      .match(signs) || []);
  }
  return forms.get(text);
}

// A letter that is typed without an accent is found with any, and a letter that is typed with one is found with that one.
const same = (shown, typed) => shown === typed || (!!shown && shown.startsWith(typed) && !accent.test(typed));

// Whether one of the texts holds what is typed. That is read in small letters: only the capitals of a title hide an accent.
export function found(typed, ...texts) {
  const words = form(String(typed || "").toLowerCase());
  return !words.length || texts.some(text => {
    const shown = form(String(text || ""));
    return shown.some((sign, place) => words.every((word, next) => same(shown[place + next], word)));
  });
}

// The Black List gives this filter its posts, not what is typed: that is read on its field.
export function offered(post) {
  return found(this.$refs.list.search, post.label);
}

// The server names the post of a failure. When it did not answer, the page does. WordPress itself answers 0 to somebody who has
// signed out since the page was opened.
function failure(body, id, status) {
  const detail = body && body.data;
  const message = body === 0 || body === "0" ? data.messages.expired : typeof detail === "string" ? detail : detail && detail.message;
  const error = new Error(typeof message === "string" && message ? message : data.messages.failed + (id ? ` (#${id})` : ""));
  error.expired = status === 401 || message === data.messages.expired;
  error.outcome = detail && detail.outcome;
  return error;
}

async function request(action, fields, timeout = 0) {
  // Without this mark, Polylang takes the request for one of the public site, and has the messages come in the language of that site.
  const params = Qs.stringify({ action, nonce: data.nonce, pll_ajax_backend: 1, ...fields });
  const id = fields.post_id || fields.id;
  let response;
  try {
    response = await axios.post(ajaxurl, params, { timeout });
  } catch (error) {
    throw failure(error.response && error.response.data, id, error.response && error.response.status);
  }
  const body = response && response.data;
  if (!body || body.success !== true) throw failure(body, id, response && response.status);
  return body.data;
}

// A fetch or sync only uses saved settings. Check again between requests in case the form changed during the batch.
function unsaved(vm) {
  if (!data.settings_failed && !vm.settingsChanged()) return false;
  vm.errors = [data.messages.unsaved];
  // The warning is above the waiting list, often off screen on a phone.
  if (vm.$nextTick) vm.$nextTick(() => {
    const alert = vm.$refs.syncError;
    if (alert) alert.scrollIntoView({ block: "center" });
  });
  return true;
}

// WordPress sends IDs as decimal strings. Keep their order even beyond JavaScript's safe integer range.
const precedes = (a, b) => a.length === b.length ? a < b : a.length < b.length;

export async function batchFetch() {
  if (this.disabled || unsaved(this)) return;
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
    let after = "0";
    let through;
    for (let page = 1; ; page++) {
      if (page > 1) await pause();
      if (this.stopFlag || unsaved(this)) return;
      const batch = await request("bulk_fetch", {
        batchSize,
        page,
        after,
        through,
        totalPages: this.total_pages,
      });
      if (this.stopFlag || unsaved(this)) return;
      if (!batch || !Array.isArray(batch.posts) || batch.posts.length > batchSize || !/^(0|[1-9]\d*)$/.test(batch.through)) throw failure();
      if (page === 1) through = String(batch.through);
      if (through !== String(batch.through)) throw failure();
      for (const item of batch.posts) {
        const id = String(item && item.ID);
        if (!/^[1-9]\d*$/.test(id) || !precedes(after, id) || precedes(through, id)) throw failure();
        posts.push(item);
        after = id;
      }
      if (batch.posts.length < batchSize || after === through) break;
      // The count may have changed since the settings page was opened.
      this.fetchingProgress = Math.min(99, Math.round((page / this.total_pages) * 100));
    }
    // A partial or interrupted list must never be offered for syncing.
    if (!posts.length) throw new Error(data.messages.empty);
    this.fetchingProgress = 100;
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
  if (this.disabled || !this.syncRequired.length || unsaved(this)) return;
  this.errors = [];
  this.stopFlag = false;
  this.disabled = this.stopStoreBtn = true;
  this.fetchingProgress = this.storingProgress = 0;
  const total = this.syncRequired.length;

  try {
    for (let i = 0; i < total; i++) {
      if (i) await pause();
      if (this.stopFlag || unsaved(this)) return;
      const post = this.syncRequired[i];
      // Only the ID is authoritative. The server reads the current title.
      const message = await request("bulk_add", { post_id: post.ID });
      if (typeof message !== "string" || !message) throw failure(null, post.ID);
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
    // The numbers of the page date from before this sync. Without an answer in a minute, they stay.
    await recount.call(this).catch(error => {
      if (error.expired && !this.errors.includes(error.message)) this.errors.push(error.message);
    });
    this.disabled = this.stopStoreBtn = false;
  }
}

// What is left to fill, read again.
async function recount() {
  const coverage = await request("afkw_coverage", {}, 60000);
  if (coverage.unreadable || !(coverage.missing >= 0)) return;
  this.focusKeywordCoverage = coverage;
  this.total_pages = coverage.pages;
  this.total_items = coverage.missing - coverage.left_out;
}

export function bulkStop() {
  // Keep controls locked until the request in flight returns.
  this.stopFlag = true;
}

export function deleteItem(id) {
  if (this.disabled) return;
  this.syncRequired = this.syncRequired.filter(item => item.ID !== id);
}

// Removes one entry of the log. The server leaves an entry alone when somebody changed its keyword, or when it was removed or
// written again from another window: that says nothing of the others. Another SEO plugin turned on meanwhile keeps them all.
async function remove(item) {
  try {
    const result = await request("delete_item", {
      id: item.post_id,
      provider: item.provider,
      reference: item.reference,
    });
    if (!result || result.removed !== true || result.outcome !== "removed" ||
        Number(result.id) !== Number(item.post_id) || result.provider !== item.provider ||
        result.reference !== item.reference) throw failure(null, item.post_id);
    return result;
  } catch (error) {
    if (!["changed", "kept", "missing"].includes(error.outcome)) throw error;
    return { stays: error.message };
  }
}

// One message for all the entries that stay for the same reason: the numbers of their posts are at its end.
function addReason(errors, message, id) {
  const place = errors.findIndex(error => error.replace(/ \(#\d+(, #\d+)*\)$/, ` (#${id})`) === message);
  if (place < 0) errors.push(message);
  else if (errors[place] !== message) errors[place] = `${errors[place].slice(0, -1)}, #${id})`;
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
      if (!item || !item.removable || !reference || !item.provider) throw failure(null, item && item.post_id);
      const result = await remove(item);
      this.ids = this.ids.filter(id => id !== reference);
      if (bulk) this.deletingProgress = Math.round(((i + 1) / references.length) * 100);
      if (result.stays) {
        addReason(this.errors, result.stays, item.post_id);
        continue;
      }

      this.sync_logs = this.sync_logs.filter(entry => entry.reference !== reference);
      // The entry is gone. What went wrong beside it is shown, once, and the removal goes on.
      if (result.notice && !this.errors.includes(result.notice)) this.errors.push(result.notice);
      if (result.warning) {
        this.errors.push(result.warning);
        return;
      }
    }
  } catch (error) {
    this.errors.push(error.message);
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
