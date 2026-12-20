---
name: mas-refactoring
description: Refactor MAS Marketing OS safely and enforce modular architecture, component boundaries, sensible file and function size, testable contracts, and regression checks. Use before designing, implementing, reviewing, reorganizing, or extending any production code, especially when a component grows, duplicates logic, or mixes responsibilities.
---

# MAS Refactoring and Modular Engineering

## 1. Establish the baseline
- Read root AGENTS.md, PROJECT_STATE.md, docs/DECISIONS.md, and docs/ARCHITECTURE.md.
- Inspect the current branch, diffs, dependency graph, public contracts, relevant tests, and behavior before changes.
- Identify the specific smell: oversized module, mixed responsibilities, repeated logic, cyclic dependencies, direct provider calls, complex branching, or poor testability.
- Define scope and acceptance criteria. Do not rewrite functioning features solely to satisfy a line count. Do not combine unrelated redesigns with a refactor.

## 2. Split by responsibility (not by arbitrary length)
- Organize feature-first, with small cohesive modules. Keep related files and feature tests together or mirror the module in the test tree according to the adopted framework.
- Separate presentation (views/components), UI state/hooks, API client, and business rules. Move complex view logic into feature hooks/services or domain functions. Reuse common design primitives only where they genuinely repeat.
- Keep transport/controllers thin; delegate use cases to application services and rules to domain modules. Put storage, external providers, API adapters and jobs behind explicit boundaries.
- Keep AI orchestration, Skills Registry, Brand Memory, Task, Approval, Integration, Compliance, Publishing, Analytics and Audit separate logical modules. Do not allow a UI component or LLM agent to invoke external publishing directly.
- Use explicit interfaces/contracts and dependency injection where it improves isolation; avoid cross-module internal imports, cyclic dependencies, catch-all utils/services, duplicated logic and unnecessary abstractions.
- Preserve stable public API, schema, permissions, brand isolation, approved content binding, idempotency and platform safety. Any externally visible behavior change needs separate documented acceptance.

## 3. File size and complexity review guidelines
The following thresholds are CTO-proposed review triggers (not absolute requirements, no automated linter is configured yet).

| Unit | Target for ordinary code | Review trigger |
|---|---|---|
| UI page/component | Prefer within 150–250 lines | Over 300 |
| Hook/controller/service/domain module | Prefer within 200–300 lines | Over 350 |
| Function/method | Prefer within 20–40 lines | Over 60 |
| File of production code | Keep focused around a single responsibility | Over 500 needs an explicit explanation and refactor assessment |

- Review coupling and complexity even when files are short. Exception examples: generated code, declarations, static schema/migrations, test fixtures, or a cohesive implementation; record why retaining a larger unit is clearer/safer. Do not fragment into dozens of tiny files merely to pass metrics.
- Do not use arbitrary hard thresholds to remove validation, logging, access controls or tests.
- Do not introduce unnecessary layers, monolithic routes, giant prompts embedded in handlers, or duplicate versions of the same approval/publishing business rule.

## 4. Run behavior-preserving refactors
1. Add or identify regression tests for existing behavior and critical edge cases.
2. Extract one cohesive responsibility at a time, preserving interfaces; keep compatibility adapters where needed.
3. Update imports and avoid new cycles, duplicate logic, or broad exposure of secrets/credentials.
4. Run relevant lint, typecheck/static analysis, unit and integration tests; run E2E/security checks where flows or trust boundaries change. Record commands and outcomes. When unavailable, mark explicitly and keep the risk visible.
5. Compare before/after structure, behavior, and relevant complexity metrics; verify no regressions in performance, auth, accessibility, approvals, external action, or persistence where affected.
6. Update documentation, decision log if behavior/architecture changes, PROJECT_STATE and HANDOFF. Use separate scoped commits/PRs and avoid destructive history changes.

## 5. Quality gate and handoff
Before completing a feature or refactor, answer:
- Is each changed module cohesive and independently testable?
- Are dependencies and module ownership explicit and free of unjustified cycles?
- Does the code avoid duplicated rules, god objects, and oversized files? Are exceptions documented?
- Are secrets, platform policy and approvals isolated and unchanged unless explicitly approved?
- Are tests and results factual and regression coverage appropriate?
- Are changed paths, risks, source of truth, and next steps recorded?

The Refactoring & Code Quality Lead reviews structure alongside the Engineering Manager and QA Lead. Surface blockers to CTO. Once a stack is approved, propose framework-appropriate lint/import/complexity checks and CI gating; do not claim those gates exist before they are configured and verified. Refactoring is continuous during delivery, not an endless cleanup phase or unrelated rewrite.
