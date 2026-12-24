/**
 * ResourceHub integration tests.
 *
 * Drives the live backend over HTTP through the full cross-component flow:
 * signup -> login -> catalog -> contributor submission -> admin approval ->
 * publication -> download gating -> contributor notification -> reports
 * and exports, plus the rejection path and role denials.
 *
 * Requires Apache/MySQL (XAMPP) running with the backend deployed.
 *
 * Usage: node tests/integration/api.test.mjs
 */

import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";

const API_BASE =
  process.env.RH_API_BASE || "http://localhost/ResourceHub-1/backend";

const stamp = Date.now();
const users = {
  student: {
    username: `intg_student_${stamp}`,
    email: `intg_student_${stamp}@example.com`,
    password: "Password123",
  },
  contributor: {
    username: "contrib_test1",
    email: "contrib_test1@example.com",
    password: "ContribPass123",
  },
  admin: {
    username: "admin_test1",
    email: "admin_test1@example.com",
    password: "AdminPass123",
  },
};

let checks = 0;
function ok(name, condition, detail) {
  checks++;
  assert.ok(condition, `${name}${detail ? ` :: ${detail}` : ""}`);
  console.log(`- ${name}: ok`);
}

async function request(path, { method = "GET", body, token } = {}) {
  const headers = { Accept: "application/json" };
  if (body !== undefined) headers["Content-Type"] = "application/json";
  if (token) headers.Authorization = `Bearer ${token}`;

  const response = await fetch(`${API_BASE}/${path.replace(/^\/+/, "")}`, {
    method,
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  // Read the body exactly once; derive both text and raw bytes from it.
  const buffer = Buffer.from(await response.arrayBuffer());
  const text = buffer.toString("utf8");
  let json = null;
  try {
    json = JSON.parse(text);
  } catch {
    json = null;
  }
  return { status: response.status, json, text, buffer, response };
}

async function login({ username, email, password }) {
  const result = await request("login.php", {
    method: "POST",
    body: { user: username, email, password },
  });
  assert.equal(result.status, 200, `login failed for ${username}`);
  return result.json.token;
}

async function signup(user) {
  return request("signup.php", {
    method: "POST",
    body: {
      user: user.username,
      email: user.email,
      password: user.password,
      confirm_password: user.password,
    },
  });
}

function cleanup() {
  const mysql =
    process.env.RH_MYSQL || "C:/xampp/mysql/bin/mysql.exe";
  const sql = [
    "USE resourcehub;",
    "DELETE FROM approval_decisions WHERE submission_id IN (SELECT id FROM submissions WHERE resource_id IN (SELECT id FROM books_table WHERE file_name LIKE 'intg_%'));",
    "DELETE FROM submissions WHERE resource_id IN (SELECT id FROM books_table WHERE file_name LIKE 'intg_%');",
    "DELETE FROM books_table WHERE file_name LIKE 'intg_%';",
    "DELETE FROM handouts_table WHERE file_name LIKE 'intg_%';",
    "DELETE FROM notifications WHERE message LIKE 'Your submission was%';",
    "DELETE FROM login WHERE username LIKE 'intg_%';",
  ].join("\n");
  try {
    const result = spawnSync(mysql, ["-u", "root", "--skip-password"], {
      input: sql,
      encoding: "utf8",
    });
    if (result.status === 0) {
      console.log("- cleanup: removed integration probe rows");
    } else {
      console.log("- cleanup: skipped (mysql CLI unavailable)");
    }
  } catch {
    console.log("- cleanup: skipped");
  }
}

try {
  console.log("ResourceHub integration tests");
  console.log(`API base: ${API_BASE}\n`);

  // --- Identity & Access -------------------------------------------------
  const signupResult = await signup(users.student);
  ok("signup returns 201", signupResult.status === 201, signupResult.text);

  const dupResult = await signup(users.student);
  ok("duplicate signup returns 409", dupResult.status === 409);

  const badLogin = await request("login.php", {
    method: "POST",
    body: {
      user: users.student.username,
      email: users.student.email,
      password: "WrongPass123",
    },
  });
  ok("wrong password returns 401", badLogin.status === 401);

  const studentToken = await login(users.student);
  ok("student login issues token", typeof studentToken === "string" && studentToken.length > 50);

  const me = await request("api/auth.php", { token: studentToken });
  ok("token verifies on auth endpoint", me.status === 200 && me.json.user.username === users.student.username);

  const unauth = await request("api/auth.php");
  ok("missing token rejected with 401", unauth.status === 401);

  // --- Academic Catalog --------------------------------------------------
  const catalog = await request("api/catalog.php");
  ok("catalog serves departments", catalog.status === 200 && catalog.json.departments.length >= 1);
  const year4 = catalog.json.departments[0].years.find((y) => y.year === 4);
  ok("catalog includes year 4 semesters", year4 && year4.semesters.length === 2);

  const catalogYear = await request("api/catalog.php?year=3");
  const flatNames = catalogYear.json.semesters
    .flatMap((s) => s.courses.map((c) => c.name))
    .join("|");
  ok("year-3 catalog includes Internet Programming 2", flatNames.includes("Internet Programming 2"));

  const badYear = await request("api/catalog.php?year=9");
  ok("invalid catalog year rejected with 400", badYear.status === 400);

  // --- Resource listing --------------------------------------------------
  const badType = await request("api/resources.php?type=dvd");
  ok("invalid resource type rejected with 400", badType.status === 400);

  const listing = await request("api/resources.php?type=book&year=2&course_name=DiscreteMaths");
  ok("book listing resolves fuzzy course", listing.status === 200 && listing.json.course === "Discrete Mathematics");

  const traversal = await request("download.php?file_name=../db_config.php");
  ok("path traversal download rejected with 400", traversal.status === 400);

  // --- Approval Workflow: approve path ----------------------------------
  const contribToken = await login(users.contributor);
  ok("fixture contributor login issues token", typeof contribToken === "string");

  const submissionBody = {
    resource_type: "book",
    year: 2,
    course_name: "DiscreteMaths",
    file_name: `intg_approve_${stamp}.pdf`,
  };
  const created = await request("api/submissions.php", {
    method: "POST",
    token: contribToken,
    body: submissionBody,
  });
  ok("contributor submission created", created.status === 201 && created.json.submission_id > 0, created.text);
  const submissionId = created.json.submission_id;

  const studentDecide = await request("api/submissions.php", {
    method: "POST",
    token: studentToken,
    body: { action: "decide", submission_id: submissionId, decision: "approved" },
  });
  ok("student decision denied with 403", studentDecide.status === 403);

  const contribQueue = await request("api/submissions.php?status=pending", {
    token: contribToken,
  });
  ok("contributor queue access denied with 403", contribQueue.status === 403);

  const adminToken = await login(users.admin);

  const queue = await request("api/submissions.php?status=pending", {
    token: adminToken,
  });
  const queueItem = queue.json.submissions.find((s) => s.submission_id === submissionId);
  ok("admin queue shows the submission", queueItem && queueItem.file_name === submissionBody.file_name);

  const beforePublish = await request(
    "api/resources.php?type=book&course_name=Discrete Mathematics"
  );
  const notYetPublished = beforePublish.json.resources.every(
    (r) => r.file_name !== submissionBody.file_name
  );
  ok("pending submission not publicly listed", notYetPublished);

  const approve = await request("api/submissions.php", {
    method: "POST",
    token: adminToken,
    body: { action: "decide", submission_id: submissionId, decision: "approved" },
  });
  ok("admin approval succeeds", approve.status === 200);

  const afterPublish = await request(
    "api/resources.php?type=book&course_name=Discrete Mathematics"
  );
  const published = afterPublish.json.resources.some(
    (r) => r.file_name === submissionBody.file_name
  );
  ok("approved resource is publicly listed", published);

  const missingFileDownload = await request(
    `download.php?file_name=${encodeURIComponent(submissionBody.file_name)}`
  );
  ok(
    "approved-but-absent PDF fails at delivery stage with 404",
    missingFileDownload.status === 404
  );

  const contribNotifications = await request("api/notifications.php", {
    token: contribToken,
  });
  const notified = contribNotifications.json.notifications.some((n) =>
    n.message.includes("approved")
  );
  ok("contributor notified of approval", notified);

  // --- Approval Workflow: reject path -----------------------------------
  const rejectSubmission = await request("api/submissions.php", {
    method: "POST",
    token: contribToken,
    body: {
      resource_type: "book",
      year: 3,
      course_name: "OperatingSystem",
      file_name: `intg_reject_${stamp}.pdf`,
    },
  });
  const rejectSubmissionId = rejectSubmission.json.submission_id;

  const noReason = await request("api/submissions.php", {
    method: "POST",
    token: adminToken,
    body: {
      action: "decide",
      submission_id: rejectSubmissionId,
      decision: "rejected",
    },
  });
  ok("rejection without reason rejected with 400", noReason.status === 400);

  const reject = await request("api/submissions.php", {
    method: "POST",
    token: adminToken,
    body: {
      action: "decide",
      submission_id: rejectSubmissionId,
      decision: "rejected",
      rejection_reason: "integration test rejection",
    },
  });
  ok("rejection with reason succeeds", reject.status === 200);

  const rejectedListing = await request(
    "api/resources.php?type=book&course_name=Operating Systems"
  );
  const rejectedLeaked = rejectedListing.json.resources.some(
    (r) => r.file_name === `intg_reject_${stamp}.pdf`
  );
  ok("rejected resource stays unpublished", !rejectedLeaked);

  const contribAfterReject = await request("api/notifications.php", {
    token: contribToken,
  });
  const reasonDelivered = contribAfterReject.json.notifications.some((n) =>
    n.message.includes("integration test rejection")
  );
  ok("rejection reason delivered to contributor", reasonDelivered);

  // --- Reporting ---------------------------------------------------------
  const contribReports = await request("api/reports.php?dataset=users", {
    token: contribToken,
  });
  ok("contributor reports access denied with 403", contribReports.status === 403);

  const usersReport = await request("api/reports.php?dataset=users", {
    token: adminToken,
  });
  ok(
    "user report reflects signups",
    usersReport.status === 200 && usersReport.json.data.total_users >= 2
  );

  const approvalsReport = await request("api/reports.php?dataset=approvals", {
    token: adminToken,
  });
  ok(
    "approval report counts decisions",
    approvalsReport.json.data.total_submissions >= 2 &&
      approvalsReport.json.data.by_status.approved >= 1 &&
      approvalsReport.json.data.by_status.rejected >= 1
  );

  const csvExport = await request(
    "api/reports.php?dataset=approvals&export=csv",
    { token: adminToken }
  );
  ok(
    "CSV export starts with header row",
    csvExport.response.headers.get("content-type").includes("text/csv") &&
      csvExport.text.startsWith("Metric,Value")
  );

  const xlsxExport = await request(
    "api/reports.php?dataset=users&export=xlsx",
    { token: adminToken }
  );
  const xlsxBytes = xlsxExport.buffer;
  ok(
    "XLSX export returns a zip workbook",
    xlsxExport.response.headers
      .get("content-type")
      .includes("spreadsheetml") &&
      xlsxBytes.length > 1000 &&
      xlsxBytes.subarray(0, 2).toString("ascii") === "PK"
  );

  console.log(`\nIntegration checks: ${checks}  Failures: 0`);
  process.exitCode = 0;
} catch (err) {
  console.error(`\nIntegration failure: ${err.message}`);
  process.exitCode = 1;
} finally {
  cleanup();
}
