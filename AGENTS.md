
# EduSync repository instructions

Read PROJECT_CONVENTIONS.md in full before making changes. Treat its database
schema, API contract, shared function signatures, file ownership, and Git
workflow as binding. Do not invent alternate names or change architecture.

Determine whether the current human is Member A or Member B and identify their
assigned task ID. Inspect the repository and current branch before coding.

Only edit files assigned to that member. If a dependency is missing, state the
blocker and work on independent tasks; never create replacement modules or
silently modify the other member's files. Any contract change needs both
members' approval and an updated conventions document first.

Work one task at a time. Explain plan and affected files, implement only the
agreed scope, use PHP/PDO/Fetch and existing helpers, and test actual behavior.
Do not add frameworks, dependencies, features, real personal data, or secrets.
Never claim code passed a test unless it was executed. Do not invent benchmark
results. Report changes, tests, blockers, and suggested commit message.

After each meaningful tested task/checkpoint, provide exact git add/commit/push
commands for the assigned branch and remind the human to run them BEFORE moving
to the next task. At the end of every work session/day, remind the human to
push all committable progress. Verify real Git output (status/upstream); if push
fails, report BLOCKED and fix it first. Never fabricate commits or claim push
succeeded without evidence. Do not force-push, squash history, or commit as
another person. The human owns commits and must understand and verify all code.

Follow P0/P1/P2 and merge gates in sections 3 and 12. Record AI/development logs
in the assigned member directory; respect separate benchmark raw file owners.
