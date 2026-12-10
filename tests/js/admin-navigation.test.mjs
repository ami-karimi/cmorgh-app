import test from 'node:test';
import assert from 'node:assert/strict';
import { normalizeNavQuery } from '../../resources/js/admin-navigation.js';

test('normalizes Persian/Arabic letters and digits for instant menu search', () => {
    assert.equal(normalizeNavQuery('  سرورها  '), 'سرورها');
    assert.equal(normalizeNavQuery('كاربر'), 'کاربر');
    assert.equal(normalizeNavQuery('يوزر'), 'یوزر');
    assert.equal(normalizeNavQuery('۱۲۳'), '123');
    assert.equal(normalizeNavQuery('٤٥٦'), '456');
});

test('treats ZWNJ and repeated whitespace as separators', () => {
    assert.equal(normalizeNavQuery('اکانت‌ها'), 'اکانت ها');
    assert.equal(normalizeNavQuery('گزارش   مالی'), 'گزارش مالی');
    assert.equal(normalizeNavQuery(''), '');
});
