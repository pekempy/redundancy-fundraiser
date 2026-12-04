var SHEET_NAME = 'Orders';
var ERROR_SHEET_NAME = 'Errors';
var HEADER = ['Submission ID', 'Date', 'Email', 'Total', 'Paid', 'Master', 'Video', 'Sent'];
var COL_SUBMISSION_ID = 1;
var COL_DATE = 2;
var COL_EMAIL = 3;
var COL_TOTAL = 4;
var COL_PAID = 5;
var COL_MASTER = 6;
var COL_VIDEO = 7;
var COL_SENT = 8;

function doPost(e) {
  var data;
  try {
    data = JSON.parse(e.postData.contents);
  } catch (err) {
    return fail('invalid JSON', null, e.postData.contents);
  }

  var submissionId = data.submission_id || data.id;
  if (!submissionId) {
    return fail('missing submission id', null, data);
  }
  var lock = LockService.getScriptLock();
  try {
    lock.waitLock(30000);
  } catch (err) {
    return fail('busy, could not acquire lock in time', submissionId, data);
  }

  try {
    if (data.event === 'submission.created') {
      handleCreated(data, submissionId);
    } else if (data.event === 'submission.confirmed') {
      handleConfirmed(submissionId);
    } else {
      return fail('unknown event: ' + data.event, submissionId, data);
    }
  } catch (err) {
    return fail('exception: ' + err, submissionId, data);
  } finally {
    lock.releaseLock();
  }

  return jsonResponse({ ok: true });
}

/** Logs every logical failure to the Errors sheet and returns the ok:false response. */
function fail(reason, submissionId, data) {
  logError(reason, submissionId, data);
  return jsonResponse({ ok: false, error: reason });
}

function logError(reason, submissionId, data) {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  var sheet = ss.getSheetByName(ERROR_SHEET_NAME);
  if (!sheet) {
    sheet = ss.insertSheet(ERROR_SHEET_NAME);
    sheet.getRange(1, 1, 1, 4).setValues([['Date', 'Submission ID', 'Reason', 'Raw payload']]);
    sheet.getRange(1, 1, 1, 4).setFontWeight('bold');
    sheet.setFrozenRows(1);
  }
  sheet.appendRow([new Date(), submissionId || '', reason, JSON.stringify(data)]);
}

function handleCreated(data, submissionId) {
  var sheet = getOrCreateSheet();
  if (findRowBySubmissionId(sheet, submissionId) !== -1) {
    return; // already recorded (duplicate/retried webhook)
  }

  var items = (data.items || []).slice().sort(function (a, b) {
    return String(a.master).localeCompare(String(b.master));
  });
  if (items.length === 0) {
    throw new Error('submission ' + submissionId + ' had no items');
  }

  var startRow = sheet.getLastRow() + 1;
  var now = new Date();

  items.forEach(function (item) {
    sheet.appendRow([
      submissionId,
      now,
      data.email || '',
      centsToDollars(data.total_cents),
      false,
      item.master,
      videoLabel(item),
      false,
    ]);
    var row = sheet.getLastRow();
    var paidCell = sheet.getRange(row, COL_PAID);
    paidCell.insertCheckboxes();
    paidCell.setValue(false);
    var sentCell = sheet.getRange(row, COL_SENT);
    sentCell.insertCheckboxes();
    sentCell.setValue(false);
  });

  var endRow = sheet.getLastRow();
  if (endRow > startRow) {
    mergeColumn(sheet, startRow, endRow, COL_SUBMISSION_ID);
    mergeColumn(sheet, startRow, endRow, COL_DATE);
    mergeColumn(sheet, startRow, endRow, COL_EMAIL);
    mergeColumn(sheet, startRow, endRow, COL_TOTAL);
    mergeColumn(sheet, startRow, endRow, COL_PAID);
  }

  mergeMasterRuns(sheet, startRow, items);
}

function mergeMasterRuns(sheet, startRow, items) {
  var row = startRow;
  var i = 0;
  while (i < items.length) {
    var j = i + 1;
    while (j < items.length && items[j].master === items[i].master) {
      j++;
    }
    var runLength = j - i;
    if (runLength > 1) {
      mergeColumn(sheet, row, row + runLength - 1, COL_MASTER);
    }
    row += runLength;
    i = j;
  }
}

function handleConfirmed(submissionId) {
  var sheet = getOrCreateSheet();
  var row = findRowBySubmissionId(sheet, submissionId);
  if (row === -1) {
    throw new Error('confirmed event for unknown submission ' + submissionId);
  }

  var paidCell = sheet.getRange(row, COL_PAID);
  paidCell.insertCheckboxes();
  paidCell.setValue(true);
}

function mergeColumn(sheet, startRow, endRow, col) {
  var range = sheet.getRange(startRow, col, endRow - startRow + 1, 1);
  range.merge();
  range.setVerticalAlignment('middle');
}

function videoLabel(item) {
  var parts = [item.show_name, item.tour, item.date_text].filter(function (v) { return v; });
  return parts.join(' | ');
}

function findRowBySubmissionId(sheet, submissionId) {
  var values = sheet.getDataRange().getValues();
  for (var r = 1; r < values.length; r++) {
    if (String(values[r][COL_SUBMISSION_ID - 1]) === String(submissionId)) {
      return r + 1; // 1-based sheet row
    }
  }
  return -1;
}

function getOrCreateSheet() {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  var sheet = ss.getSheetByName(SHEET_NAME);
  if (!sheet) {
    sheet = ss.insertSheet(SHEET_NAME);
    writeHeader(sheet);
  }
  return sheet;
}

function writeHeader(sheet) {
  sheet.getRange(1, 1, 1, HEADER.length).setValues([HEADER]);
  sheet.getRange(1, 1, 1, HEADER.length).setFontWeight('bold');
  sheet.setFrozenRows(1);
}

function resetOrdersSheet() {
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  var sheet = ss.getSheetByName(SHEET_NAME);
  if (sheet) {
    sheet.clear();
  } else {
    sheet = ss.insertSheet(SHEET_NAME);
  }
  writeHeader(sheet);
}

function centsToDollars(cents) {
  if (cents === undefined || cents === null) return '';
  return Math.round(cents) / 100;
}

function jsonResponse(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
