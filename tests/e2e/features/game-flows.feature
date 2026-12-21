Feature: That's Not a Hat game flows
  The local browser harness simulates BGA state and notification payloads without
  requiring a live table or account.

  Scenario: Draw, inspect for five seconds, pass clockwise, and let the receiver accept
    Given a local three-player game is loaded with a "clockwise" arrow
    When the active player draws a card
    Then the drawn card is visible during the inspection delay
    And the declaration picker opens automatically
    When the active player announces the custom gift "Wallet"
    Then the gift reaches player 2 following its arrow
    And the receiver can accept or challenge
    When the receiver accepts the gift
    Then the accept action is sent and the receiver prepares their next pass

  Scenario: A counter-clockwise arrow passes the gift to the previous player
    Given a local three-player game is loaded with a "counter-clockwise" arrow
    When the active player opens the declaration picker
    And the active player announces the known card "Hat"
    Then the gift reaches player 3 following its arrow

  Scenario: Match a Unicode-spaced predefined card name
    Given a local three-player game is loaded with a "clockwise" arrow
    When the active player opens the declaration picker
    And they search for "T shirt"
    Then the picker recognizes the exact normalized card as "T-shirt"
    When they choose the matching card
    Then the announcement is sent as card type 3

  Scenario: Keep a fuzzy suggestion optional instead of rewriting custom text
    Given a local three-player game is loaded with a "clockwise" arrow
    When the active player opens the declaration picker
    And they search for "Duk"
    Then the picker suggests "Duck" without rewriting the custom text
    When they keep "Duk" as a custom gift name
    Then the custom announcement "Duk" is sent unchanged

  Scenario: Reject an empty effective custom gift name
    Given a local three-player game is loaded with a "clockwise" arrow
    When the active player opens the declaration picker
    And they try to announce a name containing only a zero-width space
    Then the simulated server rejects the empty effective gift name

  Scenario: Challenge a truthful gift and reveal the penalty card
    Given a local three-player game is loaded with a "clockwise" arrow
    When the active player opens the declaration picker
    And the active player announces the known card "Hat"
    And the receiver challenges the gift
    When the simulated server reveals the truthful card
    Then the receiver has one penalty and a score of minus one
    And the penalized player receives slow-turn time

  Scenario: The third penalty ends the game and inactive players cannot act
    Given a local three-player game is loaded with a "clockwise" arrow
    And the receiver already has two penalty cards
    When the active player opens the declaration picker
    And the active player announces the known card "Hat"
    And the receiver challenges the gift
    When the simulated server reveals the truthful card
    Then the game enters its end-score state
    And inactive players cannot perform a game action

  Scenario: A disconnected active player takes a deterministic zombie action
    Given a local three-player game is loaded with a "clockwise" arrow
    When the active player disconnects during the draw state
    Then the zombie transition draws a card for the active player
    And an out-of-turn action is rejected
