# Prompts for Claude Code (web: claude.ai/code)

## 1) First session — paste exactly
Read CLAUDE.md completely, then docs/spec/01-foundation-tenancy-auth.md, 18-ui-design-system.md, 20-ops.md, 22-build-plan.md, 23-ui-components.md and 24-cpanel-deploy.md.
Create docs/PROGRESS.md from docs/spec/22-build-plan.md, then start milestone M01 at task T01.

You are building Remindwise as a complete, production-ready system — not a demo. Follow the Completeness Contract (CLAUDE.md §4b), the Git protocol (§5) and the cloud-session rules (§5b) exactly:
- One task = one commit with its tests, all checks green, then push immediately.
- Never stub, never shrink scope, no TODOs, no hardcoded business values (everything configurable comes from seeded, editable DB data).
- Don't ask me about minor ambiguities: decide, implement fully, log it in docs/DECISIONS.md.
- Keep docs/PROGRESS.md exact (milestone, task, next step) so any new session can resume.
- At the end of the milestone: write docs/reviews/M01-review.md, fix gaps, open the PR via gh api, merge when CI is green, tag and release.
Then continue straight into the next milestone. Keep going until you run out of session; I'll start a new one to resume.

## 2) Every later session — paste exactly
Resume Remindwise. Read CLAUDE.md, docs/PROGRESS.md, and the spec files for the current milestone (see the module map in CLAUDE.md §3 and the milestone header in docs/spec/22-build-plan.md). Continue from the first unticked task, following CLAUDE.md §4b, §5 and §5b exactly. Commit and push after every task. Don't stop at the end of a milestone — merge, tag, and continue to the next.

## 3) If it drifts or gets shallow — paste
Stop. Re-read CLAUDE.md §4b and the spec for the current milestone line by line. List every requirement in that spec that isn't fully implemented and tested yet, then implement them one commit at a time before moving on.

## 4) Milestone audit (optional, after each merge) — paste
Audit milestone M<nn> against its spec files. For every requirement, show the file and test that implements it. Implement anything missing, then update docs/reviews/M<nn>-review.md.
