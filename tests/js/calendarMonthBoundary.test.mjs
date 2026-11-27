import { test } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { addDays, daysBetween, movedTaskDates } from '../../resources/js/utils/calendarTaskDates.js';

const source = fs.readFileSync(new URL('../../resources/js/Pages/Centro/Index.vue', import.meta.url), 'utf8');
const state = {
    monthNames: Array.from({ length: 12 }, (_, i) => `month${i}`),
    tasksForDay: (date) => [{ id: date }],
    isMultiDayTask: () => false,
};
vm.createContext(state);
vm.runInContext(source.slice(source.indexOf('function buildCalendarGrid('), source.indexOf('function changeMonth(')), state);

test('every month finishes on Sunday with real dates and tasks, including leap years', () => {
    for (let year = 2024; year <= 2030; year++) {
        for (let month = 0; month < 12; month++) {
            const cells = state.buildCalendarGrid(year, month);
            assert.equal(cells.length % 7, 0);
            assert.equal(cells.at(-1).weekday, 6);
            const actual = cells.filter(c => !c.empty);
            assert.equal(new Set(actual.map(c => c.date)).size, actual.length);
            for (const cell of actual) {
                assert.equal(cell.tasks[0].id, cell.date);
                assert.equal(cell.taskSlots[0].id, cell.date);
                assert.equal(cell.outsideMonth, Number(cell.date.slice(5, 7)) !== month + 1);
            }
        }
    }
});

test('November continues from Monday 30 into December and December into January', () => {
    assert.equal(state.buildCalendarGrid(2026, 10).at(-1).date, '2026-12-06');
    assert.equal(state.buildCalendarGrid(2026, 11).at(-1).date, '2027-01-03');
    assert.equal(state.buildCalendarGrid(2026, 10).at(-6).date, '2026-12-01');
});

test('multi-day bars cross the month boundary without restarting and drops keep duration', () => {
    const cells = state.buildCalendarGrid(2026, 10);
    const ctx = { addDays, daysBetween, compactWeekend: { value: false } };
    vm.createContext(ctx);
    vm.runInContext(source.slice(source.indexOf('function taskDateRange('), source.indexOf('function taskTypeClass(')), ctx);
    const task = { start_date: '2026-11-30', due_date: '2026-12-03' };
    const monday = cells.find(c => c.date === task.start_date);
    const tuesday = cells.find(c => c.date === '2026-12-01');
    assert.equal(ctx.calendarTaskBarStyle({ cells }, monday, task).width, 'calc(400% + 51px)');
    assert.equal(ctx.isCalendarTaskBarStart(tuesday, task), false);
    assert.deepEqual(movedTaskDates(task, tuesday.date), { start_date: '2026-12-01', due_date: '2026-12-04' });
    assert.deepEqual(movedTaskDates(task, '2027-01-01'), { start_date: '2027-01-01', due_date: '2027-01-04' });
});
