import { dayInWords, euro } from '@/lib/format';
import type { MoneyAlerts, Transfer } from '@/types/money';

// The words for money that has to go from one broker to another one. With play money the engine moves it by itself. The page still
// says what the owner would have to do with real money.

// lines: one for each transfer, if there are several of them.
export type Notice = {
    kind: 'urgent' | 'needed' | 'on its way';
    title: string;
    lines: string[];
    text: string;
};

function why(transfer: Transfer, leastFree: number): string {
    const { from, to, reason, free } = transfer;
    switch (reason) {
        case 'little free':
            return `${free > 0 ? `Only ${euro(free)}` : 'Nothing'} is free at ${to}, and it should be at least ${euro(leastFree)}.`;
        case 'order refused':
            return `Only ${euro(free)} is free at ${to}. That was too little for an order, because ${euro(leastFree)} must stay free.`;
        case 'new broker':
            return `${to} is new on the list and has no money yet.`;
        case 'off the list':
            return `${from} is not on the list any more, so everything that is still there goes to the others.`;
    }
}

function amountAndWay({ amount, from, to }: Transfer): string {
    return `${euro(amount)} from ${from} to ${to}`;
}

function needed(transfers: Transfer[], leastFree: number): Notice {
    const [first, ...others] = transfers;
    const isMissing = transfers.some((one) => one.reason !== 'off the list');

    return {
        kind: 'needed',
        title: others.length
            ? 'Please transfer money between the brokers'
            : `Please transfer ${amountAndWay(first)}`,
        lines: others.length ? transfers.map(amountAndWay) : [],
        text: [
            ...new Set(transfers.map((one) => why(one, leastFree))),
            ...(isMissing
                ? [
                      'Until it arrives, new purchases go to the next cheapest broker.',
                  ]
                : []),
            'With real money you would have to do this now. This is play money, so the engine has already done it.',
        ].join(' '),
    };
}

function onItsWay(transfers: Transfer[]): Notice {
    const [first, ...others] = transfers;

    return {
        kind: 'on its way',
        title: others.length
            ? 'Money is on its way between the brokers'
            : `${euro(first.amount)} is on its way from ${first.from} to ${first.to}`,
        lines: others.length
            ? transfers.map(
                  (one) =>
                      `${amountAndWay(one)}, since ${dayInWords(one.sent_at)}, should be there by ${dayInWords(one.arrives_at)}`,
              )
            : [],
        text: others.length
            ? ''
            : `Since ${dayInWords(first.sent_at)}, and it should be there by ${dayInWords(first.arrives_at)}.`,
    };
}

function nothingFree(brokers: string[]): Notice {
    return {
        kind: 'urgent',
        title: `Nothing is free any more at ${brokers.join(' and ')}`,
        lines: [],
        text: 'A real broker would soon close positions there by force. So the result of the strategy would not have been possible with real money. The engine opens nothing new there until money has arrived.',
    };
}

// What is shown at the top of every page, the most important first.
export function noticesFrom(money: MoneyAlerts): Notice[] {
    const now = money.transfers.filter((one) => one.needed);
    const before = money.transfers.filter((one) => !one.needed);

    return [
        ...(money.nothing_free.length ? [nothingFree(money.nothing_free)] : []),
        ...(now.length ? [needed(now, money.least_free)] : []),
        ...(before.length ? [onItsWay(before)] : []),
    ];
}
