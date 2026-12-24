import { moment } from '@/lib/format';
import type { AccountName, Strategy } from '@/types/strategy';

// The two accounts, with their colour in every chart and table (resources/css/app.css).
export const ACCOUNTS: { key: AccountName; name: string; color: string }[] = [
    { key: 'A', name: 'as in the final test', color: 'var(--account-a)' },
    { key: 'B', name: 'at our exchanges', color: 'var(--account-b)' },
];

// What the state of this week means, and what there is to do now.
export function stateWords(strategy: Strategy): { what: string; todo: string } {
    const { list, program } = strategy;
    const next = moment(strategy.next_monday);

    switch (strategy.situation) {
        case 'first':
            return {
                what: 'Nothing has been decided yet.',
                todo: program?.running
                    ? 'The weekly program is running. It decides on its first Monday.'
                    : 'Start the weekly program. After that you see here when its first Monday is.',
            };
        case 'deciding':
            return {
                what: "The program is working on this Monday's wish list.",
                todo: 'That takes some minutes. Please leave the computer on.',
            };
        case 'ready':
            return {
                what: `The wish list is ready. Its trading hour begins ${moment(list?.trade_from)}.`,
                todo: 'Please leave the computer on until the hour is over.',
            };
        case 'trading':
            return {
                what: `The trading hour is running, until ${moment(list?.trade_until)}.`,
                todo: 'Please leave the computer on.',
            };
        case 'done':
            return {
                what: 'This week is done.',
                todo: program?.running
                    ? `Nothing to do until ${next}. The computer may be off.`
                    : `Nothing to do until ${next}. Then please start the weekly program.`,
            };
        case 'passed':
            return {
                what: 'The trading hour has passed without the program.',
                todo: 'It takes the next full hour by itself. Please leave the computer on.',
            };
        case 'stopped':
            return {
                what: {
                    none: "This Monday's wish list is not decided yet, because the weekly program is not running.",
                    decided:
                        'The wish list is ready, but the weekly program is not running.',
                    trading: 'The weekly program stopped in the trading hour.',
                }[(list?.state ?? 'none') as 'none' | 'decided' | 'trading'],
                todo: `Please start it before ${moment(strategy.last_start)}. After that this Monday is missed.`,
            };
        case 'missed':
            return {
                what: 'This Monday was not traded.',
                todo: `The old positions stay for another week. ${
                    program?.running
                        ? `The next wish list comes on ${next}.`
                        : `Please start the weekly program on ${next}.`
                }`,
            };
        case 'error':
            return {
                what: 'The weekly program cannot go on.',
                todo:
                    list?.state === 'done'
                        ? "It tries again by itself. This week's wish list is done already, only what comes after it is late."
                        : 'It tries again by itself every few minutes. Until then nothing is decided or traded.',
            };
    }
}
