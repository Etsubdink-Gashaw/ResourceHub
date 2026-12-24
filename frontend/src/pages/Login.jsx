import React, { useState } from "react";
import Navigate from "../component/Nav";
import { Link, useNavigate } from "react-router-dom";
import Footer from "../component/Footer";
import { useAuth } from "../auth/AuthContext";

function Login() {
  const [user, setUser] = useState("");
  const [password, setPassword] = useState("");
  const [email, setEmail] = useState("");
  const [error, setError] = useState("");
  const [msg, setMsg] = useState("");
  const [isLoading, setIsLoading] = useState(false);

  const { login } = useAuth();
  const navigate = useNavigate();

  const handleInput = (e, type) => {
    setError("");
    setMsg("");
    switch (type) {
      case "user":
        setUser(e.target.value);
        break;
      case "email":
        setEmail(e.target.value);
        break;
      case "password":
        setPassword(e.target.value);
        break;
      default:
        break;
    }
  };

  const handleSubmit = async (e) => {
    e.preventDefault();

    if (!user || !email || !password) {
      setError("All fields are required");
      setMsg("");
      return;
    }

    setError("");
    setMsg("Logging in...");
    setIsLoading(true);

    try {
      // Delegates to the shared API client; the backend returns a bearer
      // token on success and a failure reason otherwise.
      await login(user, email, password);
      setMsg("Logged in successfully!");
      setUser("");
      setEmail("");
      setPassword("");
      // Stay on an existing route; the old code linked to a nonexistent
      // /logindestination route.
      navigate("/");
    } catch (err) {
      setError(err.message || "Login failed. Please try again.");
      setMsg("");
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div
      className="bg-cover bg-center h-screen text-white"
      style={{ backgroundImage: "url('/images/book.png')" }}
    >
      <Navigate />
      <div className="flex m-20 ">
        <div className="flex justify-center item-center rounded shadow-4xl p-10 mt-10 bg-[rgb(35,40,32)]  ">
          <form action="" method="" onSubmit={handleSubmit}>
            <div className="w-44">
              <p className="mb-4">
                {error !== "" ? (
                  <span className="text-red-500">{error}</span>
                ) : (
                  <span className="text-green-400">{msg}</span>
                )}
              </p>
            </div>
            <label htmlFor="">Username</label>
            <br />
            <input
              type="text"
              value={user}
              onChange={(e) => handleInput(e, "user")}
              className="focus:outline-none rounded text-black"
            />
            <br />
            <label htmlFor="">Email</label>
            <br />
            <input
              type="email"
              value={email}
              onChange={(e) => handleInput(e, "email")}
              className="focus:outline-none rounded text-black"
            />
            <br />
            <label htmlFor="">Password</label>
            <br />
            <input
              type="password"
              value={password}
              onChange={(e) => handleInput(e, "password")}
              className="focus:outline-none rounded text-black"
            />
            <br />
            <br />
            <button
              type="submit"
              className="h-8 w-full bg-green-500 rounded hover:bg-green-600 disabled:bg-gray-400"
              disabled={isLoading}
            >
              {isLoading ? "Logging in..." : "Login"}
            </button>
            <p className="mt-4 text-sm">Don't have an account
              <Link to="/signup" className="text-blue-400"> signup</Link>
            </p>
          </form>
        </div>
      </div>
      <Footer />
    </div>
  );
}

export default Login;
