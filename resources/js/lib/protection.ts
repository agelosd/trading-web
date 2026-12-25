import { count, decimal, euro } from '@/lib/format';
import type { LimitRule, LimitValues, WishListFacts } from '@/types/protection';

// How a limit is shown and typed: as percent of the money at the beginning, in euros, or as a number of things.
type Unit = 'percent' | 'euro' | 'coins' | 'orders';

type Words = {
    group: string;
    title: string;
    help: string;
    counts: string;
    unit: Unit;
    before?: string;
};

const NEXT_LIST =
    'It counts from the next wish list on. The strategy does not know this number and makes its lists as before.';
const NEXT_ORDER =
    'It counts from the next order on, also in the middle of a trading hour. It does not make bets smaller that are there already.';

// Every limit in plain words, in the order of the page. The names are those of the engine (LimitRules).
export const LIMITS: Record<string, Words> = {
    list_most_in_one_coin: {
        group: 'What a wish list may want',
        title: 'Money in one coin',
        help: 'A list that wants more is refused as a whole. It does not make the bets smaller.',
        counts: NEXT_LIST,
        unit: 'percent',
        before: 'at most',
    },
    list_most_together: {
        group: 'What a wish list may want',
        title: 'Money in all coins together',
        help: 'Bets on a rise and on a fall are added up. A list that wants more is refused as a whole.',
        counts: NEXT_LIST,
        unit: 'percent',
        before: 'at most',
    },
    list_fewest_coins: {
        group: 'What a wish list may want',
        title: 'Coins that get money',
        help: 'A list with fewer coins is refused as a whole.',
        counts: NEXT_LIST,
        unit: 'coins',
        before: 'at least',
    },
    order_most_in_one_coin: {
        group: 'What may be there after an order',
        title: 'Money in one coin',
        help: 'An order that would bring more is not traded. One that makes a bet smaller always is.',
        counts: NEXT_ORDER,
        unit: 'percent',
        before: 'at most',
    },
    order_most_together: {
        group: 'What may be there after an order',
        title: 'Money in all coins together',
        help: 'The same for all coins together.',
        counts: NEXT_ORDER,
        unit: 'percent',
        before: 'at most',
    },
    largest_fall: {
        group: 'When it is stopped',
        title: 'Fall below its highest value',
        help: 'After such a fall all its positions are closed, and it gets no new wish list until you say "go on".',
        counts: 'It counts from the next check on. The engine checks every ten minutes.',
        unit: 'euro',
    },
    most_orders_a_minute: {
        group: 'All versions together',
        title: 'Orders a minute',
        help: 'More within 60 seconds are not traded: a program that has gone mad must not do much.',
        counts: 'It counts from the next order on.',
        unit: 'orders',
        before: 'at most',
    },
};

// A limit that this page does not know yet is shown with its name in the engine.
export function wordsOf(name: string): Words {
    return (
        LIMITS[name] ?? {
            group: 'Others',
            title: name,
            help: '',
            counts: '',
            unit: 'coins',
        }
    );
}

// The names of these limits, in the order of the page.
export function namesOf(values: LimitValues): string[] {
    const known = Object.keys(LIMITS);
    const place = (name: string) =>
        known.includes(name) ? known.indexOf(name) : known.length;

    return Object.keys(values).sort((a, b) => place(a) - place(b));
}

// Those that somebody has changed. The engine has set all others by itself.
export function changedIn(
    values: LimitValues,
    standards: LimitValues,
): string[] {
    return namesOf(values).filter((name) => values[name] !== standards[name]);
}

// "version-1, what a wish list may want", or "All versions together".
export function placeOf(name: string, version: string | null): string {
    const { group } = wordsOf(name);

    return version === null ? group : `${version}, ${beginSmall(group)}`;
}

export function beginSmall(text: string): string {
    return text.charAt(0).toLowerCase() + text.slice(1);
}

// Without the last digits, in which 0.07 * 100 is not 7.
function rounded(value: number): number {
    return Number(value.toFixed(6));
}

// The number that is typed for a value of the engine, and back. money: euros at the beginning.
export function typedFrom(name: string, value: number, money: number): number {
    const factor = { percent: 100, euro: money, coins: 1, orders: 1 };

    return rounded(value * factor[wordsOf(name).unit]);
}

export function valueFrom(name: string, typed: number, money: number): number {
    const factor = { percent: 100, euro: money, coins: 1, orders: 1 };

    return rounded(typed / factor[wordsOf(name).unit]);
}

// What somebody has typed, or null if it is no number. A comma is as good as a point: "5,5" is 5.5. In euros, coins and orders
// (not in a percentage) they separate thousands if three digits follow: "20,000" and "20.000" are 20000.
export function numberFrom(name: string, text: string): number | null {
    const typed = text.replace(/[€%\s]/g, '').replaceAll(',', '.');
    const thousands = /^\d{1,3}(\.\d{3})+$/.test(typed);
    const plain =
        thousands && wordsOf(name).unit !== 'percent'
            ? typed.replaceAll('.', '')
            : typed;

    return /^-?(\d+\.?\d*|\.\d+)$/.test(plain) ? Number(plain) : null;
}

// "5 %", "€20,000", "50"; with money also what a percentage is in euros.
export function limitText(name: string, value: number, money?: number): string {
    switch (wordsOf(name).unit) {
        case 'percent':
            return `${decimal(value * 100)} %${money === undefined ? '' : ` (${euro(value * money)})`}`;
        case 'euro':
            return euro(value * (money ?? 0));
        default:
            return count(value);
    }
}

// The engine forgives so much, as a part of the money: 0.05000000001 is still 5 % (WishRules).
const ROUNDING = 1e-6;

// What was wrong with a wish list if this number had been the limit, for example "had 5 % in its largest bet". Empty: nothing.
export function wrongWith(
    list: WishListFacts,
    name: string,
    value: number,
): string {
    const found = list.values[name];
    switch (name) {
        case 'list_most_in_one_coin':
            return found > value + ROUNDING
                ? `had ${limitText(name, found)} in its largest bet`
                : '';
        case 'list_most_together':
            return found > value + ROUNDING
                ? `had ${limitText(name, found)} in all coins together`
                : '';
        case 'list_fewest_coins':
            return found < value ? `gave money to ${count(found)} coins` : '';
        default:
            return '';
    }
}

// An order may never be allowed less than a list: otherwise a list could be accepted that can never be traded.
const PAIRS = [
    { order: 'order_most_in_one_coin', list: 'list_most_in_one_coin' },
    { order: 'order_most_together', list: 'list_most_together' },
];

// From where to where a limit may be changed now, and why not further.
export function allowed(
    name: string,
    rule: LimitRule,
    values: LimitValues,
): { smallest: number; largest: number; why: string } {
    let { smallest, largest } = rule;
    let why = '';
    for (const { order, list } of PAIRS) {
        if (name === order && values[list] > smallest) {
            smallest = values[list];
            why = 'Not less, because a wish list may want that much.';
        }
        if (name === list && values[order] < largest) {
            largest = values[order];
            why = 'Not more, because an order may not bring more than that.';
        }
    }

    return { smallest, largest, why };
}
