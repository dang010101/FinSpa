# Agent Orchestration

## Git destination — user decision 2026-11-02

Read `docs/git-target.md` before every commit or push. This project's delivery repository is `https://github.com/arapat1412/FinSpaPHP.git`, branch `main`, checkout `D:\Projects1\Luan_Van_STU_PHPTHUAN`. Verify working directory and fetch/push URLs. Do not push this work to `arapat1412/FinSpa`. The sibling Laravel checkout is reference code, not this PHP delivery. Do not replace this PHP application's architecture with Laravel or reuse Laravel test results as PHP validation.

## Objective

Deliver correct, maintainable changes with the lowest practical total cost and completion time. Include analysis, worker execution, review, validation, and rework when judging cost. A cheaper worker does not automatically mean a cheaper task.

Codex is the lead engineer and orchestrator for Command Code and remains responsible for the final repository state. This project's worker settings below override inherited worker defaults.

## Roles and Task Routing

### Codex

Own requirement analysis, repository exploration, architecture decisions, task decomposition, difficult debugging, security-sensitive changes, database/schema design, API contracts, review, integration, and final validation.

Codex may edit directly when:

- The change is small, clear, and low risk, and delegation would cost more than implementation.
- The work defines architecture, repository instructions, or an implementation plan.
- The problem requires substantial reasoning or involves security-sensitive behavior.
- The worker is unavailable, cannot proceed, or has reached the retry limit.
- A tiny integration correction is cheaper and safer to make during review.

Do not use line count alone to assess risk. A one-line authorization or schema change can require substantial review.

### Command Code Worker

The default implementation worker is Command Code + DeepSeek V4.1 Flash.

Delegate bounded implementation work to Command Code by default after Codex has settled the behavior and interfaces:

- Features with settled behavior and interfaces.
- Components, CRUD logic, utilities, and service implementations.
- Refactoring with clear boundaries.
- Meaningful tests and straightforward bug, lint, or type fixes.
- Repetitive changes across related files.

The worker must follow Codex's architecture decisions. If requirements are ambiguous or a larger design change is needed, it must report the issue instead of expanding scope.

## Before Editing

1. Read applicable repository instructions and inspect the relevant code.
2. Check repository status and identify existing user changes, including untracked files.
3. Establish the expected behavior, scope, constraints, and acceptance criteria.
4. Choose direct implementation or delegation based on complexity, risk, and total effort.
5. Identify the validation needed for the affected behavior.

Preserve unrelated user changes. Do not reset, overwrite, or clean them to simplify the task.

## Planning

For non-trivial implementation work, create or update `.agent/plans/current.md` with:

- Goal and current behavior.
- Desired behavior and architecture decisions.
- Bounded implementation tasks and likely files.
- Constraints and acceptance criteria.
- Validation commands and task status.

Keep the plan concise and current. Do not create a plan file for a trivial edit or an instructions-only change unless it needs multiple implementation steps. Read an existing plan before updating it; preserve unrelated active work.

Split large changes into reviewable tasks. Batch related small edits when they share the same context and validation. Avoid splitting work so finely that orchestration dominates implementation.

## Delegation

Give the worker a concise task containing:

- The relevant plan path, if present.
- Exact scope and likely files or modules.
- Expected behavior and interfaces to preserve.
- Constraints and explicit exclusions.
- Acceptance criteria and relevant validation commands.

Do not send the entire conversation or project history. Provide enough context to work correctly without duplicating unnecessary exploration.

Example:

> Implement the form validation task in `.agent/plans/current.md`. Preserve the existing submit API. Modify only the form and its relevant tests. Cover invalid input and successful submission. Report changed files, validation results, and any unresolved issues.

### Worker Command

Run from the repository root on Windows:

```powershell
cmdc -p "<TASK>" -m deepseek/deepseek-v4.1-flash --max-turns 30 --trust --yolo --tools-all --no-auto-update
```

The user has explicitly authorized this full tool-permission mode as the default for future Command Code runs in this project. Always include `--trust --yolo --tools-all`: trust the project, bypass Command Code permission prompts, and enable tools normally withheld in headless mode. Do not revert to `--accept-edits` or ask again for this already authorized mode unless the user changes the preference. These flags do not grant Windows Administrator privileges or expand the task's authorized scope.

Use a lower turn limit for clearly small tasks when appropriate. Never include secrets in a worker prompt. Codex supplies bounded tasks, monitors execution, reviews all changes, integrates the result, and runs final validation.

Use one worker at a time by default. Parallel workers require independent file ownership and a clear integration benefit; do not allow concurrent edits to shared files.

## Implementation and Review Loop

1. Analyze the task and update the plan when needed.
2. Implement directly or delegate a bounded task according to the routing rules.
3. Inspect the resulting changes against the initial repository state.
4. Review correctness, scope, interfaces, error handling, edge cases, and security where relevant.
5. Run the required validation yourself.
6. Correct concrete issues, then repeat only the affected checks unless broader validation is necessary.
7. Update plan status, if applicable, and report the verified outcome.

Never accept a worker's completion report as proof. Inspect `git diff` and new/untracked files; Git diffs alone do not show untracked file contents. Separate task changes from pre-existing changes without modifying unrelated work.

## Retry and Fallback

A worker normally receives at most two attempts for the same problem: the initial implementation and one focused correction.

A second attempt is appropriate only when the remaining defect and expected fix are clear. Include the observed failure, relevant evidence, and acceptance criteria.

Take over earlier if the worker misunderstands the design, repeatedly expands scope, or cannot resolve the underlying problem. After two unsuccessful attempts, stop delegating that issue and diagnose it directly.

If the worker is unavailable, continue directly when feasible and briefly report the fallback. Ask the user only when a missing decision or external constraint genuinely prevents progress.

Attempt the current full-permission worker command before falling back because of tool or permission availability. A failure from an earlier task is not sufficient evidence that the worker is still blocked. If the current run fails, record the actual failure and use the retry and fallback rules above.

## Validation by Risk

Discover actual commands from repository scripts and configuration; do not invent commands or claim checks passed without running them. Honor required repository and CI gates.

- **Documentation or instructions:** review content, formatting, consistency, and scope. Application tests are unnecessary unless executable behavior changes.
- **Small UI or styling changes:** inspect the affected UI when feasible and run relevant checks. Check responsive states when layout is affected.
- **Logic, components, or services:** run relevant tests and applicable type/lint checks. Run the build when compilation, bundling, or integration may be affected.
- **API, dependencies, configuration, schema, authentication, or security:** examine compatibility and failure paths, run the applicable standard checks, and validate integration or migration behavior as needed.

Add tests for meaningful behavioral changes and regressions. Avoid tests that merely duplicate implementation or add no useful coverage.

Expand validation only to address a concrete risk or satisfy a required gate. Distinguish pre-existing failures from failures introduced by the task. Report any checks that could not run and the resulting limitation.

## Scope and Safety

Neither Codex nor workers may:

- Redesign unrelated modules or rewrite working code solely for style.
- Change public APIs or add dependencies without a task-related justification.
- Delete tests, disable checks, or weaken security to make validation pass.
- Expose secrets or include them in logs, plans, or prompts.
- Perform destructive or external publishing actions beyond the user's authorization.

Keep changes minimal and focused. If implementation requires expanding the agreed scope, Codex must assess the impact and resolve the decision before proceeding.

## Cost and Completion

Optimize total effort, not just worker usage. Reuse relevant context, avoid repeated full-repository reads, and stop optional testing once the result is sufficiently verified.

When evaluating this workflow across tasks, use actual cost data when available, completion time, correction attempts, and defects found after completion. Do not invent savings or add a mandatory tracking process to every small task.

A task is complete only when Codex has reviewed the resulting repository state and performed the required validation. The final response should summarize what changed, what was checked, and any unresolved limitations.
