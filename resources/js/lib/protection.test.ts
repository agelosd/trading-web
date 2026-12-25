import { describe, expect, test } from 'vite-plus/test';
import {
    allowed,
    changedIn,
    LIMITS,
    limitText,
    namesOf,
    numberFrom,
    placeOf,
    typedFrom,
    valueFrom,
    wordsOf,
    wrongWith,
} from '@/lib/protection';

const MONEY = 100_000;

// The limits of the engine (LimitRules), with their borders.
const RULES: Record<string, [number, number]> = {
    list_most_in_one_coin: [0.01, 0.2],
    list_most_together: [0.5, 5],
    list_fewest_coins: [1, 100],
    order_most_in_one_coin: [0.01, 0.3],
    order_most_together: [0.5, 6],
    largest_fall: [0.05, 0.5],
    most_orders_a_minute: [30, 600],
};

// Every number that can be typed for a limit: percentages with two digits behind the point, everything else without any.
function numbersFor(name: string): number[] {
    const [smallest, largest] = RULES[name];
    const step = wordsOf(name).unit === 'percent' ? 0.01 : 1;
    const from = typedFrom(name, smallest, MONEY);
    const steps = Math.round((typedFrom(name, largest, MONEY) - from) / step);

    return Array.from({ length: steps + 1 }, (_, index) =>
        Number((from + index * step).toFixed(2)),
    );
}

// Some of them, because writing a number in words of a language is slow.
function someNumbersFor(name: string): number[] {
    return numbersFor(name).filter((_, index) => index % 7 === 0);
}

function inThousands(text: string, sign: string): string {
    return text.replace(/\B(?=(\d{3})+(?!\d))/g, sign);
}

// The ways in which somebody may write a number.
function waysOf(name: string, number: number): string[] {
    const text = String(number);
    if (wordsOf(name).unit === 'percent') {
        const long = number.toFixed(2);

        return [
            text,
            text.replace('.', ','),
            `${text}%`,
            ` ${text} % `,
            text.includes('.') ? long : text,
            text.includes('.') ? long.replace('.', ',') : text,
        ];
    }

    return [
        text,
        ` ${text} `,
        `€${text}`,
        `${text} €`,
        inThousands(text, ','),
        inThousands(text, '.'),
        inThousands(text, ' '),
        `€${inThousands(text, ',')}`,
    ];
}

test('every limit of the engine has words of its own', () => {
    expect(Object.keys(LIMITS)).toEqual(Object.keys(RULES));
    expect(wordsOf('something_new').title).toBe('something_new');
});

describe.each(Object.keys(RULES))('%s', (name) => {
    test('every allowed number is understood, however it is written', () => {
        const wrong = someNumbersFor(name).flatMap((number) =>
            waysOf(name, number)
                .filter((way) => numberFrom(name, way) !== number)
                .map((way) => [way, number, numberFrom(name, way)]),
        );

        expect(wrong).toEqual([]);
    });

    test('what the page writes can be typed again', () => {
        const euros = wordsOf(name).unit === 'euro' ? MONEY : undefined;
        const wrong = someNumbersFor(name).filter((number) => {
            const value = valueFrom(name, number, MONEY);

            return numberFrom(name, limitText(name, value, euros)) !== number;
        });

        expect(wrong).toEqual([]);
    });

    test('a number is still the same after the engine has kept it', () => {
        const wrong = numbersFor(name).filter((number) => {
            const value = valueFrom(name, number, MONEY);

            return typedFrom(name, value, MONEY) !== number;
        });

        expect(wrong).toEqual([]);
    });

    test.each([
        '',
        ' ',
        'abc',
        '€',
        '%',
        '.',
        ',',
        '-',
        '5..5',
        '1,2,3',
        '--5',
        '5-5',
        '5e3',
        '0x10',
        '1/2',
        'NaN',
        'Infinity',
        '20,00,0',
        '20.000,5',
    ])('"%s" is no number', (nonsense) => {
        expect(numberFrom(name, nonsense)).toBeNull();
    });
});

test('a comma separates thousands only where nobody types parts of one', () => {
    expect(numberFrom('largest_fall', '20,000')).toBe(20_000);
    expect(numberFrom('largest_fall', '20.000')).toBe(20_000);
    expect(numberFrom('largest_fall', '1,500,000')).toBe(1_500_000);
    expect(numberFrom('largest_fall', '20000,00')).toBe(20_000);
    expect(numberFrom('largest_fall', '20,00')).toBe(20);
    expect(numberFrom('largest_fall', '2000,000')).toBe(2_000);
    expect(numberFrom('list_most_together', '1,500')).toBe(1.5);
    expect(numberFrom('list_most_in_one_coin', '5,5')).toBe(5.5);
});

test('a number below zero is a number, and the borders refuse it', () => {
    expect(numberFrom('largest_fall', '-5')).toBe(-5);
});

test('a limit is written as people read it', () => {
    expect(limitText('list_most_in_one_coin', 0.05)).toBe('5 %');
    expect(limitText('list_most_in_one_coin', 0.05, MONEY)).toBe(
        '5 % (€5,000)',
    );
    expect(limitText('order_most_together', 3, MONEY)).toBe('300 % (€300,000)');
    expect(limitText('largest_fall', 0.2, MONEY)).toBe('€20,000');
    expect(limitText('list_fewest_coins', 50, MONEY)).toBe('50');
    expect(limitText('most_orders_a_minute', 150)).toBe('150');
});

test('the history says where a limit belongs', () => {
    expect(placeOf('largest_fall', 'version-1')).toBe(
        'version-1, when it is stopped',
    );
    expect(placeOf('most_orders_a_minute', null)).toBe('All versions together');
});

test('the limits are in the order of the page, and unknown ones are last', () => {
    expect(
        namesOf({
            something_new: 1,
            largest_fall: 0.2,
            order_most_in_one_coin: 0.1,
            list_most_in_one_coin: 0.05,
        }),
    ).toEqual([
        'list_most_in_one_coin',
        'order_most_in_one_coin',
        'largest_fall',
        'something_new',
    ]);
});

test('only what somebody has changed counts as changed', () => {
    const standards = {
        largest_fall: 0.2,
        list_most_in_one_coin: 0.05,
        list_most_together: 2,
    };

    expect(changedIn(standards, standards)).toEqual([]);
    expect(
        changedIn(
            {
                largest_fall: 0.15,
                list_most_in_one_coin: 0.05,
                list_most_together: 2.5,
            },
            standards,
        ),
    ).toEqual(['list_most_together', 'largest_fall']);
});

test.each(Object.keys(RULES))(
    'typing the number of the engine again takes the change back: %s',
    (name) => {
        const standards: Record<string, number> = {
            list_most_in_one_coin: 0.05,
            list_most_together: 2,
            list_fewest_coins: 50,
            order_most_in_one_coin: 0.1,
            order_most_together: 3,
            largest_fall: 0.2,
            most_orders_a_minute: 150,
        };
        const typed = String(typedFrom(name, standards[name], MONEY));
        const value = valueFrom(name, numberFrom(name, typed) ?? 0, MONEY);

        expect(changedIn({ [name]: value }, standards)).toEqual([]);
    },
);

describe('what was wrong with a wish list if a number had been the limit', () => {
    const list = {
        monday: '2027-01-04',
        values: {
            list_most_in_one_coin: 0.05000000001,
            list_most_together: 1.234,
            list_fewest_coins: 130,
        },
    };

    test.each([
        ['list_most_in_one_coin', 0.045, 'had 5 % in its largest bet'],
        ['list_most_in_one_coin', 0.0499, 'had 5 % in its largest bet'],
        ['list_most_in_one_coin', 0.05, ''],
        ['list_most_in_one_coin', 0.06, ''],
        ['list_most_together', 1.2, 'had 123.4 % in all coins together'],
        ['list_most_together', 1.2339995, ''],
        ['list_most_together', 1.24, ''],
        ['list_fewest_coins', 131, 'gave money to 130 coins'],
        ['list_fewest_coins', 130, ''],
        ['list_fewest_coins', 50, ''],
        ['order_most_in_one_coin', 0.01, ''],
        ['largest_fall', 0.05, ''],
    ])('%s at %d', (name, value, wrong) => {
        expect(wrongWith(list, name, value)).toBe(wrong);
    });
});

describe('an order may never be allowed less than a list', () => {
    const values = {
        list_most_in_one_coin: 0.05,
        list_most_together: 2,
        order_most_in_one_coin: 0.1,
        order_most_together: 3,
        largest_fall: 0.2,
    };
    const bordersOf = (name: string) => {
        const [smallest, largest] = RULES[name];
        const found = allowed(
            name,
            { standard: smallest, smallest, largest, whole: false },
            values,
        );

        return [found.smallest, found.largest, found.why !== ''];
    };

    test.each([
        ['list_most_in_one_coin', [0.01, 0.1, true]],
        ['list_most_together', [0.5, 3, true]],
        ['order_most_in_one_coin', [0.05, 0.3, true]],
        ['order_most_together', [2, 6, true]],
        ['largest_fall', [0.05, 0.5, false]],
    ])('%s', (name, borders) => {
        expect(bordersOf(name)).toEqual(borders);
    });
});
