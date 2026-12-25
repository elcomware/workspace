/** Lost is an archive register filter, not a visible board lane. */
export function visiblePipelineStage(
    stage: string,
    list: boolean,
    selected: string,
): boolean {
    if (!list) return stage !== 'Lost';
    return selected ? stage === selected : stage !== 'Lost';
}
