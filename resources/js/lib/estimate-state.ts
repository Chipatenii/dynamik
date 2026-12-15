// Only the request for the current inputs may publish an estimate or an error.
// Changing a field invalidates the request even if the user changes it back.
export type Estimate = {
    amount: string;
    applicationFee: string;
    youReceive: string;
    charges: string;
    monthlyRepayment: string | null;
    totalRepayment: string;
    firstRepaymentDate: string;
};

type Feedback =
    | { status: 'success'; estimate: Estimate }
    | { status: 'invalid'; errors: Partial<Record<string, string>> }
    | { status: 'failed' };

type State = { status: 'idle' } | { status: 'pending'; request: number } | Feedback;

type Event =
    { type: 'edit' } | { type: 'submit'; request: number } | { type: 'finish'; request: number; feedback: Feedback };

export function estimateState(state: State, event: Event): State {
    if (event.type === 'edit') return { status: 'idle' };
    if (event.type === 'submit') return { status: 'pending', request: event.request };
    return state.status === 'pending' && state.request === event.request ? event.feedback : state;
}
