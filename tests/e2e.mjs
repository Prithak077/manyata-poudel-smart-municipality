// Smart Municipality - automated end-to-end test (83 checks), run over HTTP against a FRESH database.
// Usage:  node tests/e2e.mjs http://localhost/smart_municipality [outputFolder]
// Needs Node.js 18+. The sample certificates it downloads are saved in the output folder (default: system temp).
import { writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
const BASE = (process.argv[2] || "http://localhost/smart_municipality").replace(/\/$/, "");
const OUT = process.argv[3] || tmpdir();
let pass = 0, fail = 0;
const results = [];
function check(name, cond, extra = "") {
  if (cond) pass++; else fail++;
  results.push(`${cond ? "PASS" : "FAIL"}  ${name}${!cond && extra ? "  -> " + extra : ""}`);
}

class Client {
  constructor() { this.cookies = {}; }
  cookieHeader() { return Object.entries(this.cookies).map(([k, v]) => `${k}=${v}`).join("; "); }
  store(res) {
    for (const c of res.headers.getSetCookie?.() || []) {
      const [kv] = c.split(";"); const [k, v] = kv.split("=");
      if (v === "deleted" || v === "") delete this.cookies[k]; else this.cookies[k] = v;
    }
  }
  async req(path, opts = {}, follow = true) {
    let url = path.startsWith("http") ? path : BASE + path;
    let res;
    for (let i = 0; i < 6; i++) {
      res = await fetch(url, { ...opts, redirect: "manual", headers: { ...(opts.headers || {}), Cookie: this.cookieHeader(), Referer: BASE + "/" } });
      this.store(res);
      if (follow && res.status >= 300 && res.status < 400 && res.headers.get("location")) {
        url = new URL(res.headers.get("location"), url).toString();
        opts = {}; // follow as GET
        continue;
      }
      break;
    }
    const buf = Buffer.from(await res.arrayBuffer());
    return { status: res.status, url, body: buf.toString("latin1"), buf, headers: res.headers };
  }
  get(p, follow = true) { return this.req(p, {}, follow); }
  async csrf(path) {
    const r = await this.get(path);
    const m = r.body.match(/name="csrf_token" value="([a-f0-9]+)"/);
    return m ? m[1] : null;
  }
  async post(path, fields, files = {}, { csrfFrom, noCsrf = false, follow = true } = {}) {
    const fd = new FormData();
    if (!noCsrf) fd.append("csrf_token", await this.csrf(csrfFrom || path));
    for (const [k, v] of Object.entries(fields)) fd.append(k, v);
    for (const [k, f] of Object.entries(files)) fd.append(k, new Blob([f.data], { type: f.type }), f.name);
    return this.req(path, { method: "POST", body: fd }, follow);
  }
}

// ---- test files ----------------------------------------------------------
const pdf = (label) => ({ name: label + ".pdf", type: "application/pdf",
  data: Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n% ${label} ${Math.random()}\ntrailer<</Root 1 0 R>>\n%%EOF`) });
const png = (label) => ({ name: label + ".png", type: "image/png", data: Buffer.concat([
  Buffer.from("89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d4944415478da63f8cfc0f01f0005000201a0d5b0ce0000000049454e44ae426082", "hex"),
  Buffer.from(label)]) }); // trailing bytes after IEND keep it valid but unique
const fakePdf = { name: "fake.pdf", type: "application/pdf", data: Buffer.from("just some text pretending to be a pdf") };
const phpFile = { name: "shell.php", type: "application/x-php", data: Buffer.from("<?php echo 'hacked'; ?>") };
const bigPdf = { name: "big.pdf", type: "application/pdf", data: Buffer.concat([Buffer.from("%PDF-1.4\n"), Buffer.alloc(2.5 * 1024 * 1024, 65)]) };
const sameFile = pdf("shared-hospital-record"); // reused across two applications (document-hash duplicate)

const flashText = (b) => (b.match(/alert-(success|danger|warning|info)[^>]*>[\s\S]*?<\/div>\s*(<ul[\s\S]*?<\/ul>)?/g) || []).join(" ").replace(/<[^>]+>/g, " ").replace(/\s+/g, " ");
const appIdFrom = (url) => Number((url.match(/id=(\d+)/) || [])[1]);

const run = Date.now().toString().slice(-6);
const A = new Client(), B = new Client(), ADM = new Client(), PUB = new Client(), OFF = new Client();

// ===== Registration =========================================================
const regA = { full_name: "Sita Sharma", email: `sita${run}@example.com`, phone: "98" + run + "11", citizenship_no: "27-01-75-" + run,
  gender: "Female", date_of_birth: "1995-04-12", district: "Kathmandu", municipality: "Kathmandu Metropolitan City", ward_no: "4",
  tole: "Baneshwor <script>alert(1)</script>", password: "Sita12345", password_confirm: "Sita12345", agree: "1" };
let r = await A.post("/register.php", regA);
check("register citizen A -> dashboard", r.url.includes("/citizen/dashboard.php") && r.body.includes("Namaste, Sita"), r.url);

r = await PUB.post("/register.php", { ...regA, phone: "98" + run + "99", citizenship_no: "11-" + run });
check("duplicate email rejected", r.body.includes("An account with this email already exists"));
r = await PUB.post("/register.php", { ...regA, email: `x${run}@example.com`, phone: "12345" });
check("invalid phone rejected", r.body.includes("10-digit Nepali mobile number"));
r = await PUB.post("/register.php", { ...regA, email: `y${run}@example.com`, phone: "98" + run + "98", password: "short", password_confirm: "short" });
check("weak password rejected", r.body.includes("at least 8 characters"));
r = await PUB.post("/register.php", { ...regA, email: `z${run}@example.com`, phone: "98" + run + "97", date_of_birth: "2020-01-01" });
check("under-16 rejected", r.body.includes("at least 16"));

const regB = { ...regA, full_name: "Ram Bahadur Thapa", email: `ram${run}@example.com`, phone: "97" + run + "22", citizenship_no: "33-02-70-" + run, gender: "Male", tole: "Koteshwor" };
r = await B.post("/register.php", regB);
check("register citizen B", r.url.includes("/citizen/dashboard.php"));

// ===== Applications =========================================================
const birth = { service: "BIRTH", child_name: "Aarav Sharma", gender: "Male", date_of_birth: "2026-11-20", place_of_birth: "Paropakar Maternity Hospital, Thapathali",
  father_name: "Hari Sharma", mother_name: "Sita Sharma", grandfather_name: "Krishna Sharma", ward_no: "4", permanent_address: "Baneshwor, Kathmandu-4", declare: "1" };
// document type ids from seed: BIRTH 1-4, DEATH 5-7, RECOMMEND 8-10
r = await A.post("/citizen/apply.php?service=BIRTH", birth, { "documents[1]": sameFile, "documents[2]": pdf("father-ctz"), "documents[3]": png("mother-ctz") });
const birthId = appIdFrom(r.url);
const birthRef = (r.body.match(/SM-BIR-\d{6}-[0-9A-F]{4}/) || [])[0];
check("birth application submitted", r.url.includes("view_application.php") && birthId > 0 && !!birthRef, flashText(r.body));
check("birth shows Pending + 3 documents", r.body.includes("Pending") && r.body.includes("Documents (3)"));

r = await A.post("/citizen/apply.php?service=BIRTH", birth, { "documents[1]": pdf("a"), "documents[2]": pdf("b"), "documents[3]": pdf("c") });
check("exact duplicate birth blocked", r.body.includes("already been applied for") && r.body.includes(birthRef), flashText(r.body));

r = await A.post("/citizen/apply.php?service=BIRTH", { ...birth, child_name: "Other Child" }, { "documents[1]": fakePdf, "documents[2]": pdf("b"), "documents[3]": pdf("c") });
check("fake PDF rejected", /does not match|not a valid PDF/.test(r.body), flashText(r.body));
r = await A.post("/citizen/apply.php?service=BIRTH", { ...birth, child_name: "Other Child" }, { "documents[1]": phpFile, "documents[2]": pdf("b"), "documents[3]": pdf("c") });
check(".php upload rejected", r.body.includes("only PDF, JPG and PNG"));
r = await A.post("/citizen/apply.php?service=BIRTH", { ...birth, child_name: "Other Child" }, { "documents[1]": bigPdf, "documents[2]": pdf("b"), "documents[3]": pdf("c") });
check("file over 2 MB rejected", r.body.includes("larger than 2 MB"), flashText(r.body));
r = await A.post("/citizen/apply.php?service=BIRTH", { ...birth, child_name: "Other Child" }, { "documents[1]": pdf("a") });
check("missing required document rejected", r.body.includes("Upload: Father"));
r = await A.post("/citizen/apply.php?service=BIRTH", { ...birth, child_name: "Future Child", date_of_birth: "2099-01-01" }, { "documents[1]": pdf("a"), "documents[2]": pdf("b"), "documents[3]": pdf("c") });
check("future date of birth rejected", r.body.includes("not in the future"));
r = await A.post("/citizen/apply.php?service=BIRTH", { ...birth, child_name: "No Csrf" }, { "documents[1]": pdf("a"), "documents[2]": pdf("b"), "documents[3]": pdf("c") }, { noCsrf: true });
check("POST without CSRF token refused", r.body.includes("form expired") || !r.url.includes("view_application"));

const death = { service: "DEATH", deceased_name: "Gopal Prasad Sharma", gender: "Male", deceased_citizenship_no: "12-01-40-" + run, date_of_death: "2026-11-25",
  place_of_death: "Bir Hospital, Kathmandu", cause_of_death: "Cardiac arrest", age_at_death: "78", informant_relation: "Son", ward_no: "4", declare: "1" };
r = await A.post("/citizen/apply.php?service=DEATH", death, { "documents[5]": pdf("death-record"), "documents[6]": pdf("deceased-ctz"), "documents[7]": pdf("informant-ctz") });
const deathId = appIdFrom(r.url);
check("death application submitted", deathId > 0, flashText(r.body));

const rec = { service: "RECOMMEND", recommendation_type: "Permanent Residence", purpose: "To open a bank account at a commercial bank",
  addressed_to: "Nabil Bank Ltd., New Baneshwor Branch", details: "I have lived in Ward 4 since 2010 and need a residence recommendation for the bank.", declare: "1" };
r = await A.post("/citizen/apply.php?service=RECOMMEND", rec, { "documents[8]": png("own-ctz") });
const recId = appIdFrom(r.url);
check("recommendation submitted", recId > 0, flashText(r.body));
r = await A.post("/citizen/apply.php?service=RECOMMEND", rec, { "documents[8]": png("own-ctz2") });
check("duplicate open recommendation blocked", r.body.includes("already been applied for"));

// ===== Access control =======================================================
r = await B.get(`/citizen/view_application.php?id=${birthId}`);
check("citizen B cannot open A's application", !r.body.includes("Aarav Sharma") && r.body.includes("Application not found"));
const docIds = [...(await A.get(`/citizen/view_application.php?id=${birthId}`)).body.matchAll(/download\.php\?id=(\d+)/g)].map((m) => Number(m[1]));
r = await B.get(`/download.php?id=${docIds[0]}`);
check("citizen B cannot download A's document", r.status === 404);
r = await A.get(`/download.php?id=${docIds[0]}`);
check("owner can download own document", r.status === 200 && r.buf.subarray(0, 5).toString() === "%PDF-");
r = await B.get("/admin/dashboard.php");
check("citizen cannot open admin pages", r.url.includes("/citizen/dashboard.php") && r.body.includes("do not have permission"));
r = await PUB.get("/citizen/dashboard.php");
check("guest redirected to login", r.url.includes("/login.php"));
r = await PUB.get(`/download.php?id=${docIds[0]}`);
check("guest cannot download documents", r.url.includes("/login.php"));
r = await A.get(`/certificate.php?id=${birthId}`);
check("certificate unavailable before approval", r.body.includes("available only after"));

// ===== Public tracking =====================================================
r = await PUB.get(`/track.php?ref=${birthRef}`);
check("public tracking shows status", r.body.includes(birthRef) && r.body.includes("Pending") && !r.body.includes("Aarav"));
r = await PUB.get(`/track.php?ref=SM-XXX-000000-0000`);
check("tracking unknown reference", r.body.includes("No application was found"));

// ===== Admin ===============================================================
r = await ADM.post("/login.php", { email: "admin@smartmunicipality.gov.np", password: "wrong-password" });
check("admin wrong password refused", r.body.includes("Incorrect email or password"));
r = await ADM.post("/login.php", { email: "' OR '1'='1' -- ", password: "' OR '1'='1" });
check("SQL injection login refused", r.body.includes("Incorrect email or password"));
r = await ADM.post("/login.php", { email: "admin@smartmunicipality.gov.np", password: "Admin@12345" });
check("admin login -> admin dashboard", r.url.includes("/admin/dashboard.php") && r.body.includes("Work queue"));
check("admin dashboard lists new application", r.body.includes(birthRef));

r = await ADM.get(`/admin/applications.php?q=${encodeURIComponent("Sita' OR 1=1 -- ")}`);
check("search with SQL characters is safe", r.status === 200 && r.body.includes("No applications match"));
r = await ADM.get(`/admin/applications.php?status=pending&service=1`);
check("filter by status + service", r.body.includes(birthRef));
r = await ADM.get(`/admin/view_application.php?id=${birthId}`);
check("XSS in citizen data is escaped", r.body.includes("&lt;script&gt;alert(1)&lt;/script&gt;") && !r.body.includes("<script>alert(1)</script>"));

const adminView = `/admin/view_application.php?id=${birthId}`;
r = await ADM.post(adminView, { id: birthId, action: "decision", new_status: "approved", remarks: "" });
check("cannot approve before documents are verified", r.body.includes("Verify every document"), flashText(r.body));

r = await ADM.get(adminView);
const adDocIds = [...new Set([...r.body.matchAll(/name="doc_id" value="(\d+)"/g)].map((m) => m[1]))];
check("admin sees 3 documents to verify", adDocIds.length === 3);
r = await ADM.post(adminView, { id: birthId, action: "verify_doc", doc_id: adDocIds[0], decision: "verified", doc_remarks: "" });
check("verify document -> status Under Review", r.body.includes("Document marked as verified") && r.body.includes("Under Review"));
r = await ADM.post(adminView, { id: birthId, action: "verify_doc", doc_id: adDocIds[1], decision: "rejected", doc_remarks: "" });
check("rejecting a document needs a remark", r.body.includes("Write why the document is rejected"));
r = await ADM.post(adminView, { id: birthId, action: "verify_doc", doc_id: adDocIds[1], decision: "rejected", doc_remarks: "Scan is blurred, upload a clear copy" });
check("document rejected with remark", r.body.includes("Document marked as rejected"));
r = await ADM.post(adminView, { id: birthId, action: "verify_doc", doc_id: adDocIds[2], decision: "verified" });
r = await ADM.post(adminView, { id: birthId, action: "decision", new_status: "documents_required", remarks: "Please re-upload the father's citizenship." });
check("ask citizen for documents", r.body.includes("Documents Required") && r.body.includes("citizen has been notified"));

// citizen re-uploads
r = await A.get("/citizen/dashboard.php");
check("citizen sees 'upload now' alert", r.body.includes("needs documents") || r.body.includes("needs documents for your"));
r = await A.get("/citizen/notifications.php");
check("citizen got notification", r.body.includes("Documents Required"));
r = await A.get(`/citizen/view_application.php?id=${birthId}`);
const repId = (r.body.match(/name="replace\[(\d+)\]"/) || [])[1];
check("re-upload form shown for rejected document", !!repId && r.body.includes("Scan is blurred"));
r = await A.post(`/citizen/view_application.php?id=${birthId}`, { id: birthId, action: "resubmit", note: "Uploaded a clearer scan." }, { [`replace[${repId}]`]: pdf("father-ctz-clear") });
check("re-submission -> back to Pending", r.body.includes("sent back to the office") && r.body.includes("Pending"), flashText(r.body));

// admin verifies and approves
r = await ADM.get(adminView);
const newDoc = [...new Set([...r.body.matchAll(/name="doc_id" value="(\d+)"/g)].map((m) => m[1]))].find((d) => !adDocIds.includes(d));
r = await ADM.post(adminView, { id: birthId, action: "verify_doc", doc_id: newDoc, decision: "verified" });
r = await ADM.post(adminView, { id: birthId, action: "decision", new_status: "approved", remarks: "Registered in the birth register." });
check("birth approved", r.body.includes("is now: Approved"), flashText(r.body));
const certNo = (r.body.match(/SMC-BIRTH-\d{4}-\d{6}/) || [])[0];
check("certificate number issued", !!certNo);

r = await A.get(`/certificate.php?id=${birthId}`);
check("citizen downloads certificate PDF", r.status === 200 && r.headers.get("content-type") === "application/pdf" && r.buf.subarray(0, 5).toString() === "%PDF-" && r.body.includes(certNo));
writeFileSync(`${OUT}/birth-certificate.pdf`, r.buf);
r = await B.get(`/certificate.php?id=${birthId}`);
check("other citizen cannot download the certificate", r.headers.get("content-type") !== "application/pdf");
r = await PUB.get(`/verify.php?no=${certNo}`);
check("public verification: valid", r.body.includes("Valid certificate") && r.body.includes("Aarav Sharma"));
r = await PUB.get(`/verify.php?no=SMC-BIRTH-2026-999999`);
check("public verification: invalid number", r.body.includes("Not valid"));
r = await PUB.get(`/track.php?ref=${birthRef}`);
check("tracking shows Approved", r.body.includes("Approved") && r.body.includes("certificate is ready"));

// ===== Duplicate detection =================================================
r = await B.post("/citizen/apply.php?service=BIRTH", { ...birth, mother_name: "Gita Sharma", permanent_address: "Koteshwor" },
  { "documents[1]": sameFile, "documents[2]": pdf("b-father"), "documents[3]": pdf("b-mother") });
const dupId = appIdFrom(r.url);
check("near-duplicate birth accepted for review", dupId > 0, flashText(r.body));
r = await ADM.get(`/admin/view_application.php?id=${dupId}`);
check("admin warned about possible duplicate", r.body.includes("Possible duplicate") && r.body.includes(birthRef) && r.body.includes("identical document file"));
const dupDocs = [...new Set([...r.body.matchAll(/name="doc_id" value="(\d+)"/g)].map((m) => m[1]))];
for (const d of dupDocs) await ADM.post(`/admin/view_application.php?id=${dupId}`, { id: dupId, action: "verify_doc", doc_id: d, decision: "verified" });
r = await ADM.post(`/admin/view_application.php?id=${dupId}`, { id: dupId, action: "decision", new_status: "approved" });
check("approval blocked until duplicates confirmed", r.body.includes("tick the confirmation box"));
r = await ADM.post(`/admin/view_application.php?id=${dupId}`, { id: dupId, action: "decision", new_status: "rejected", remarks: "" });
check("reject needs a reason", r.body.includes("A reason is required"));
r = await ADM.post(`/admin/view_application.php?id=${dupId}`, { id: dupId, action: "decision", new_status: "rejected", remarks: "Duplicate of " + birthRef + ". The same hospital record was already used." });
check("duplicate rejected with reason", r.body.includes("is now: Rejected"));
r = await B.get(`/citizen/view_application.php?id=${dupId}`);
check("citizen B sees rejection reason", r.body.includes("Rejected") && r.body.includes("Duplicate of"));
r = await ADM.post(`/admin/view_application.php?id=${dupId}`, { id: dupId, action: "decision", new_status: "approved" });
check("closed application cannot change", r.body.includes("not allowed"));

// ===== Death + recommendation flows ========================================
r = await ADM.get(`/admin/view_application.php?id=${deathId}`);
for (const d of new Set([...r.body.matchAll(/name="doc_id" value="(\d+)"/g)].map((m) => m[1]))) await ADM.post(`/admin/view_application.php?id=${deathId}`, { id: deathId, action: "verify_doc", doc_id: d, decision: "verified" });
r = await ADM.post(`/admin/view_application.php?id=${deathId}`, { id: deathId, action: "decision", new_status: "approved" });
check("death approved", r.body.includes("is now: Approved"), flashText(r.body));
r = await A.get(`/certificate.php?id=${deathId}`);
check("death certificate PDF", r.buf.subarray(0, 5).toString() === "%PDF-");
writeFileSync(`${OUT}/death-certificate.pdf`, r.buf);
r = await B.post("/citizen/apply.php?service=DEATH", { ...death, deceased_name: "Gopal P. Sharma" }, { "documents[5]": pdf("x"), "documents[6]": pdf("y"), "documents[7]": pdf("z") });
check("second death registration of same citizenship no. blocked", r.body.includes("already been applied for"));

r = await ADM.get(`/admin/view_application.php?id=${recId}`);
for (const d of new Set([...r.body.matchAll(/name="doc_id" value="(\d+)"/g)].map((m) => m[1]))) await ADM.post(`/admin/view_application.php?id=${recId}`, { id: recId, action: "verify_doc", doc_id: d, decision: "verified" });
r = await ADM.post(`/admin/view_application.php?id=${recId}`, { id: recId, action: "decision", new_status: "approved", remarks: "Verified with ward records." });
check("recommendation approved", r.body.includes("is now: Approved"));
r = await A.get(`/certificate.php?id=${recId}`);
check("recommendation letter PDF", r.buf.subarray(0, 5).toString() === "%PDF-");
writeFileSync(`${OUT}/recommendation-letter.pdf`, r.buf);

// ===== Admin management =====================================================
r = await ADM.post("/admin/services.php", { action: "update_service", service_id: "3", description: "Request a ward recommendation letter for residence, relationship, income, bank account and more.", fee: "250", processing_days: "2", is_active: "1" });
check("service fee updated", r.body.includes("has been updated") && r.body.includes('value="250.00"'));
r = await ADM.post("/admin/services.php", { action: "add_doc", service_id: "3", doc_name: "Passport-size photograph", doc_required: "1" });
check("document type added", r.body.includes("Passport-size photograph"));
r = await PUB.get("/index.php");
check("home page shows updated fee and new document", r.body.includes("Rs. 250.00") && r.body.includes("Passport-size photograph"));
const newTypeId = (r.body.length, (await ADM.get("/admin/services.php")).body.match(/Passport-size photograph[\s\S]*?name="doc_type_id" value="(\d+)"/) || [])[1];
r = await ADM.post("/admin/services.php", { action: "remove_doc", service_id: "3", doc_type_id: newTypeId });
check("document type removed", r.body.includes("removed from the form"));

r = await ADM.get("/admin/citizens.php");
const citizenBId = (r.body.match(new RegExp(`Ram Bahadur Thapa[\\s\\S]*?name="citizen_id" value="(\\d+)"`)) || [])[1];
r = await ADM.post("/admin/citizens.php", { citizen_id: citizenBId, action: "toggle" });
check("citizen deactivated", r.body.includes("has been deactivated"));
r = await new Client().post("/login.php", { email: regB.email, password: regB.password });
check("deactivated citizen cannot log in", r.body.includes("deactivated"));
r = await B.get("/citizen/dashboard.php");
check("deactivated citizen's open session is ended", r.url.includes("/login.php"));
await ADM.post("/admin/citizens.php", { citizen_id: citizenBId, action: "toggle" });
r = await ADM.post("/admin/citizens.php", { citizen_id: citizenBId, action: "reset_password" });
const temp = (r.body.match(/Temporary password for Ram Bahadur Thapa: ([A-Za-z]{6}\d{2})/) || [])[1];
check("password reset gives temporary password", !!temp);
r = await B.post("/login.php", { email: regB.email, password: temp });
check("citizen logs in with temporary password", r.url.includes("/citizen/dashboard.php"));
r = await B.post("/citizen/profile.php", { action: "password", current_password: temp, password: "RamNew2026", password_confirm: "RamNew2026" });
check("citizen changes password", r.body.includes("password has been changed"));
r = await B.post("/citizen/profile.php", { action: "profile", email: regB.email, phone: "97" + run + "23", district: "Lalitpur", municipality: "Lalitpur Metropolitan City", ward_no: "5", tole: "Pulchowk" });
check("citizen updates profile", r.body.includes("profile has been updated") && r.body.includes("Pulchowk"));

r = await ADM.post("/admin/admins.php", { action: "create", full_name: "Manyata Poudel", designation: "Ward Secretary, Ward 4", email: `officer${run}@smartmunicipality.gov.np`, phone: "", password: "Officer123" });
check("super admin creates officer", r.body.includes("Administrator account created"));
r = await OFF.post("/login.php", { email: `officer${run}@smartmunicipality.gov.np`, password: "Officer123" });
check("officer logs in", r.url.includes("/admin/dashboard.php"));
r = await OFF.get("/admin/admins.php");
check("officer cannot manage administrators", r.body.includes("Only the super administrator"));

r = await ADM.get("/admin/reports.php");
check("reports page", r.status === 200 && r.body.includes("Status by service") && r.body.includes("Officer workload"));
r = await ADM.get("/admin/applications.php?export=csv");
check("CSV export", (r.headers.get("content-type") || "").includes("text/csv") && r.body.includes(birthRef));
r = await ADM.post("/admin/notifications.php", { action: "read_all" });
check("admin marks notifications read", r.body.includes("All notifications marked as read"));

// ===== Login lockout (last, it locks the account for 15 minutes) ==========
const L = new Client();
for (let i = 0; i < 5; i++) await L.post("/login.php", { email: regA.email, password: "nope" + i });
r = await L.post("/login.php", { email: regA.email, password: regA.password });
check("lockout after 5 failed logins", r.body.includes("Too many failed attempts"));

// ===== Logout ==============================================================
r = await A.post("/logout.php", {}, {}, { csrfFrom: "/citizen/dashboard.php" });
check("logout", r.url.includes("/login.php") && r.body.includes("logged out"));
r = await A.get("/citizen/dashboard.php");
check("after logout dashboard needs login", r.url.includes("/login.php"));

console.log(results.join("\n"));
console.log(`\n${pass} passed, ${fail} failed`);
writeFileSync(`${OUT}/ids.json`, JSON.stringify({ birthId, deathId, recId, dupId, birthRef, certNo }));
process.exit(fail ? 1 : 0);
