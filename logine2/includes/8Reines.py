def is_safe(board, row, col):
    """
    Vérifie si une reine peut être placée sur la ligne `row` et la colonne `col`.
    """
    for i in range(row):
        # Vérifie la colonne et les diagonales
        if board[i] == col or \
           board[i] - i == col - row or \
           board[i] + i == col + row:
            return False
    return True

def solve_n_queens(n):
    """
    Trouve toutes les solutions pour placer `n` reines sur un échiquier `n x n`.
    """
    solutions = []
    board = [-1] * n  # Initialisation du plateau avec -1, signifiant aucune reine placée

    def place_queen(row):
        """
        Place une reine sur chaque ligne de manière récursive.
        """
        if row == n:
            # Si toutes les reines sont placées, ajoute la solution
            solutions.append(board[:])
        else:
            for col in range(n):
                if is_safe(board, row, col):
                    board[row] = col
                    place_queen(row + 1)
                    board[row] = -1  # Backtrack

    place_queen(0)
    return solutions

# Utilisation pour un échiquier de 8x8
solutions = solve_n_queens(4)
print("Nombre de solutions trouvées:", len(solutions))
for solution in solutions:
    print(solution)
