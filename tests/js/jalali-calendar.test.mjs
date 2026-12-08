import test from 'node:test';
import assert from 'node:assert/strict';
import { calendarCells, gregorianDate, jalaliParts, normalizeDigits, parseInput, jalaliPicker } from '../../resources/js/jalali-calendar.js';

test('Persian and Arabic digits normalize and Jalali date round-trips', () => {
    assert.equal(normalizeDigits('۱۴۰۵/٠٨/۲۱ ۱۴:۳۰'), '1405/08/21 14:30');
    assert.deepEqual(parseInput('۱۴۰۵/٠٨/۲۱ ۱۴:۳۰'), {year:1405,month:8,day:21,time:'14:30'});
    assert.deepEqual(jalaliParts(gregorianDate(1405,8,21)), {year:1405,month:8,day:21});
});
test('calendar today uses Tehran date across the UTC midnight boundary', () => {
    assert.deepEqual(jalaliParts(new Date('2026-03-20T21:00:00Z'), true), {year:1405,month:1,day:1});
});
test('month lengths, leap Esfand and Saturday-first padding', () => {
    assert.equal(calendarCells(1405,1).filter(c=>c.day).length,31);
    assert.equal(calendarCells(1405,7).filter(c=>c.day).length,30);
    assert.equal(calendarCells(1403,12).filter(c=>c.day).length,30);
    assert.equal(calendarCells(1404,12).filter(c=>c.day).length,29);
    assert.equal(calendarCells(1405,1).findIndex(c=>c.day===1),(gregorianDate(1405,1).getUTCDay()+1)%7);
});
test('invalid dates, times and Gregorian inputs are rejected', () => {
    for (const value of ['2026/11/12 14:30','1405/13/01 00:00','1405/07/31 12:00','1404/12/30 12:00','1405/08/21 24:00','1405/08/21 12:60']) assert.equal(parseInput(value),null);
});
test('month navigation crosses year boundary and picker preserves selected time', () => {
    const picker=jalaliPicker('1405/12/20 15:45');
    picker.$refs={trigger:{focus(){}}};
    picker.sync(); picker.move(1);
    assert.equal(picker.year,1406); assert.equal(picker.month,1);
    picker.choose(3); assert.equal(picker.value,'1406/01/03 15:45');
    picker.time='09:10'; picker.updateTime(); assert.equal(picker.value,'1406/01/03 09:10');
    picker.clear(); assert.equal(picker.value,'');
});
