import assert from 'node:assert/strict';
import test from 'node:test';
import { visiblePipelineStage } from '../../Modules/Sales/resources/js/Components/pipeline-stage.ts';

await test('the visual board never shows Lost, even when a prior list filter was retained', () => {
    assert.equal(visiblePipelineStage('Lost', false, 'Lost'), false);
    assert.equal(visiblePipelineStage('New', false, 'Lost'), true);
    assert.equal(visiblePipelineStage('Won', false, ''), true);
});

await test('a list shows closed lost enquiries only on explicit demand', () => {
    assert.equal(visiblePipelineStage('Lost', true, ''), false);
    assert.equal(visiblePipelineStage('Lost', true, 'Lost'), true);
    assert.equal(visiblePipelineStage('Proposal', true, 'Lost'), false);
    assert.equal(visiblePipelineStage('Proposal', true, 'Proposal'), true);
    assert.equal(visiblePipelineStage('Won', true, ''), true);
});
