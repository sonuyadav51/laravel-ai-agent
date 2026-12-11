<?php

namespace SonuYadav\AiAgent\Support;

/**
 * How dangerous a tool is. The agent decides what to do in code, never in the prompt:
 * Read and Write tools run straight away; Risky tools stop the run until a person approves.
 */
enum Risk: string
{
    case Read = 'read';      // looks things up, changes nothing
    case Write = 'write';    // small, reversible changes (add a note, tag a record)
    case Risky = 'risky';    // spends money, contacts a customer, deletes, or touches many records
}
